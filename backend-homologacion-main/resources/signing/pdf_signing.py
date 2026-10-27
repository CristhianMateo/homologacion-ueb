"""PAdES signing worker. Secrets enter through stdin and stay in process memory."""
import base64
import asyncio
import hashlib
import io
import json
import logging
import re
import sys
from datetime import datetime, timezone
from pathlib import Path

from asn1crypto import core, crl, pem
from cryptography import x509
from pyhanko.keys import load_certs_from_pemder
from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
from pyhanko.pdf_utils import generic
from pyhanko.pdf_utils.reader import PdfFileReader
from pyhanko.sign import signers
from pyhanko.sign.diff_analysis import DEFAULT_DIFF_POLICY, DiffResult, ModificationLevel
from pyhanko.sign.diff_analysis.policies import StandardDiffPolicy
from pyhanko.sign.diff_analysis.rules.file_structure_rules import CatalogModificationRule
from pyhanko.sign.signers.pdf_signer import DSSContentSettings, SigDSSPlacementPreference
from pyhanko.sign.fields import MDPPerm, SigSeedSubFilter
from pyhanko.sign.validation import validate_pdf_signature
from pyhanko.sign.validation.status import SignatureCoverageLevel
from pyhanko_certvalidator import CertificateValidator, ValidationContext
from pyhanko_certvalidator.errors import ExpiredError, InsufficientRevinfoError, NotYetValidError, PathBuildingError, PathValidationError, RevokedError
from securitydata_trust import TrustFailure, inspect as inspect_trust, refresh as refresh_trust


class SignatureFailure(ValueError):
    def __init__(self, code, identity_comparison=None, identity_reason=None):
        self.code = code
        self.identity_comparison = identity_comparison
        self.identity_reason = identity_reason
        super().__init__(code)


def run_stage(name, callback):
    try:
        return callback()
    except Exception as exception:
        exception.signing_stage = getattr(exception, 'signing_stage', name)
        raise


def failure_code(exception):
    current, seen = exception, set()
    while current is not None and id(current) not in seen:
        seen.add(id(current))
        if isinstance(current, (SignatureFailure, TrustFailure)):
            return current.code
        for kind, code in [(RevokedError, 'SIGN_CERTIFICATE_REVOKED'), (ExpiredError, 'SIGN_CERTIFICATE_EXPIRED'), (NotYetValidError, 'SIGN_CERTIFICATE_NOT_YET_VALID'), (InsufficientRevinfoError, 'SIGN_REVOCATION_UNAVAILABLE'), (PathBuildingError, 'SIGN_CHAIN_UNTRUSTED'), (PathValidationError, 'SIGN_CERTIFICATE_INVALID')]:
            if isinstance(current, kind):
                return code
        current = current.__cause__ or current.__context__
    return {'certificate': 'SIGN_CERTIFICATE_OPEN_FAILED', 'identity': 'SIGN_IDENTITY_UNREADABLE', 'chain': 'SIGN_CERTIFICATE_INVALID', 'pdf_sign': 'SIGN_PDF_CREATION_ERROR', 'pdf_verify': 'SIGN_PDF_VERIFICATION_ERROR'}.get(getattr(exception, 'signing_stage', ''), 'SIGN_ENGINE_FAILURE')


def identity_text(raw):
    for _ in range(3):
        if isinstance(raw, str):
            return raw
        if not isinstance(raw, bytes):
            break
        try:
            raw = core.Asn1Value.load(raw, strict=True).native
        except ValueError:
            text = raw.decode('utf-8')
            if text.isprintable():
                return text
            break
    raise SignatureFailure('SIGN_IDENTITY_UNREADABLE', identity_reason='encoding')


def context(roots_path, crls_path):
    certificates = list(load_certs_from_pemder([roots_path]))
    roots = [certificate for certificate in certificates if certificate.subject == certificate.issuer]
    if not roots:
        raise ValueError("No configured trust roots")
    raw = Path(crls_path).read_bytes()
    revocations = (
        [crl.CertificateList.load(data) for _, _, data in pem.unarmor(raw, multiple=True)]
        if pem.detect(raw) else [crl.CertificateList.load(raw)]
    )
    # Only administrator-managed trust and revocation data. No network requests to
    # URLs supplied by untrusted certificates. Missing/expired CRLs fail closed.
    return ValidationContext(
        trust_roots=roots, other_certs=[certificate for certificate in certificates if certificate not in roots], crls=revocations, allow_fetching=False,
        revocation_mode="require",
    )


def identity(certificate, expected):
    try:
        return check_identity(certificate, expected)
    except SignatureFailure as exception:
        if exception.code == 'SIGN_IDENTITY_UNREADABLE':
            parsed = x509.load_der_x509_certificate(certificate.dump())
            exception.identity_structure = {
                'reason': exception.identity_reason,
                'subject_oids': [attribute.oid.dotted_string for attribute in parsed.subject],
                'extension_oids': [extension.oid.dotted_string for extension in parsed.extensions],
                'alternative_oids': [],
            }
            for extension in parsed.extensions:
                if isinstance(extension.value, x509.SubjectAlternativeName):
                    for name in extension.value:
                        if isinstance(name, x509.OtherName):
                            exception.identity_structure['alternative_oids'].append(name.type_id.dotted_string)
                        elif isinstance(name, x509.DirectoryName):
                            exception.identity_structure['alternative_oids'].extend(attribute.oid.dotted_string for attribute in name.value)
        raise


def check_identity(certificate, expected):
    parsed = x509.load_der_x509_certificate(certificate.dump())
    holder_oids = {x509.ObjectIdentifier('1.3.6.1.4.1.37746.3.1'): 'securitydata', x509.ObjectIdentifier('1.3.6.1.4.1.59382.3.1'): 'lazzate'}
    identifiers, sources = [], set()

    def collect(value, oid):
        identifiers.append(value)
        sources.add(holder_oids[oid])

    for oid in holder_oids:
        for attribute in parsed.subject.get_attributes_for_oid(oid):
            collect(attribute.value, oid)
    for extension in parsed.extensions:
        if extension.oid in holder_oids:
            collect(identity_text(extension.value.value), extension.oid)
        elif isinstance(extension.value, x509.SubjectAlternativeName):
            for name in extension.value:
                if isinstance(name, x509.OtherName) and name.type_id in holder_oids:
                    collect(identity_text(name.value), name.type_id)
                elif isinstance(name, x509.DirectoryName):
                    for oid in holder_oids:
                        for attribute in name.value.get_attributes_for_oid(oid):
                            collect(attribute.value, oid)
    source = next(iter(sources)) if len(sources) == 1 else 'documented_holder'
    if not identifiers:
        source = 'subject_serial_number'
        identifiers = [attribute.value for attribute in parsed.subject.get_attributes_for_oid(x509.NameOID.SERIAL_NUMBER)]
    normalized = {re.sub(r"[^A-Z0-9]", "", number.upper()) for number in identifiers}
    if len(normalized) != 1 or not all(normalized):
        raise SignatureFailure('SIGN_IDENTITY_UNREADABLE', identity_reason='conflicting' if len(normalized) > 1 else 'missing')
    number = normalized.pop()
    expected = re.sub(r"[^A-Z0-9]", "", expected.upper())
    if number not in {expected, "IDCEC" + expected} or not expected:
        mask = lambda value: '****' + (value[-4:] if len(value) > 4 else '')
        raise SignatureFailure('SIGN_IDENTITY_MISMATCH', {'account': mask(expected), 'certificate': mask(number), 'source': source})


def inspect_external_signature(signed_path, original_path, expected):
    """Cryptography and PDF correspondence only; NEVER establishes CA trust.

    The internal FirmaEC adapter combines this with an authenticated validation
    receipt from the institution's configured FirmaEC service.
    """
    original = Path(original_path).read_bytes()
    signed = Path(signed_path).read_bytes()
    if not signed.startswith(original) or len(signed) <= len(original):
        raise SignatureFailure('SIGN_PDF_INTEGRITY')
    with io.BytesIO(signed) as source, io.BytesIO(original) as original_source:
        reader = PdfFileReader(source, strict=True)
        original_reader = PdfFileReader(original_source, strict=True)
        signatures = reader.embedded_regular_signatures
        if original_reader.embedded_regular_signatures or len(signatures) != 1:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        signature = signatures[0]
        identity(signature.signer_cert, expected)
        certificate = x509.load_der_x509_certificate(signature.signer_cert.dump())
        now = datetime.now(timezone.utc)
        if certificate.not_valid_before_utc > now:
            raise SignatureFailure('SIGN_CERTIFICATE_NOT_YET_VALID')
        if certificate.not_valid_after_utc < now:
            raise SignatureFailure('SIGN_CERTIFICATE_EXPIRED')
        status = validate_pdf_signature(signature, ValidationContext(trust_roots=[], allow_fetching=False))
        if not status.intact or not status.valid:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        if status.coverage != SignatureCoverageLevel.ENTIRE_FILE or not status.docmdp_ok:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        base = reader.get_historical_resolver(original_reader.total_revisions - 1)
        # First signatures create an AcroForm and may add a certification policy.
        # Compare against an empty form without altering the persisted original.
        if '/AcroForm' not in base.root:
            empty_form = generic.DictionaryObject({generic.pdf_name('/Fields'): generic.ArrayObject()})
            flags = reader.root['/AcroForm'].get('/SigFlags')
            if flags is not None:
                if not isinstance(flags, generic.NumberObject) or flags not in (1, 3):
                    raise SignatureFailure('SIGN_PDF_INTEGRITY')
                empty_form[generic.pdf_name('/SigFlags')] = flags
            base.root['/AcroForm'] = empty_form
        permissions = reader.root.get('/Perms')
        if permissions is not None and (not isinstance(permissions, generic.DictionaryObject) or set(permissions) != {'/DocMDP'} or permissions['/DocMDP'] is not signature.sig_object):
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        rules = DEFAULT_DIFF_POLICY.global_rules
        policy = StandardDiffPolicy(global_rules=[CatalogModificationRule(ignored_keys=rules[0].ignored_keys | {'/Perms'}), *rules[1:]], form_rule=DEFAULT_DIFF_POLICY.form_rule)
        try:
            differences = policy.review_file(reader, base)
        except Exception as exception:
            raise SignatureFailure('SIGN_PDF_INTEGRITY') from exception
        if not isinstance(differences, DiffResult) or differences.modification_level > ModificationLevel.FORM_FILLING or not differences.changed_form_fields.issubset({signature.field_name}):
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        return {
            'certificate_fingerprint': hashlib.sha256(signature.signer_cert.dump()).hexdigest(),
            'certificate_serial': str(certificate.serial_number),
            'signed_at': (signature.self_reported_timestamp or now).isoformat(),
            'verified_at': now.isoformat(),
            'verified_hash': hashlib.sha256(signed).hexdigest(),
            'original_hash': hashlib.sha256(original).hexdigest(),
            'provider': 'pyHanko-cryptographic-inspection-only',
            'trust_validated': False,
            'timestamp_trusted': False,
        }


def verify(signed_path, original_path, expected, roots_path, crls_path):
    original = Path(original_path).read_bytes()
    signed = Path(signed_path).read_bytes()
    if not signed.startswith(original) or len(signed) <= len(original):
        raise SignatureFailure('SIGN_PDF_INTEGRITY')
    with io.BytesIO(signed) as source:
        reader = PdfFileReader(source, strict=True)
        signatures = reader.embedded_regular_signatures
        if len(signatures) != 1:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        signature = signatures[0]
        identity(signature.signer_cert, expected)
        status = validate_pdf_signature(signature, context(roots_path, crls_path))
        if not status.bottom_line or not status.intact or not status.valid or not status.trusted:
            raise SignatureFailure('SIGN_CERTIFICATE_INVALID')
        if status.coverage != SignatureCoverageLevel.ENTIRE_FILE or not status.docmdp_ok:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        return {
            "certificate_fingerprint": hashlib.sha256(signature.signer_cert.dump()).hexdigest(),
            "signed_at": (signature.self_reported_timestamp or datetime.now(timezone.utc)).isoformat(),
            "verified_at": datetime.now(timezone.utc).isoformat(),
            "verified_hash": hashlib.sha256(signed).hexdigest(),
            "original_hash": hashlib.sha256(original).hexdigest(),
            "provider": "pyHanko-0.36.0-PAdES",
            "revocation": "validated-with-administrator-managed-crls",
            "timestamp_trusted": False,
        }


def sign(request):
    try:
        signer = run_stage('certificate', lambda: signers.SimpleSigner.load_pkcs12_data(
            base64.b64decode(request["certificate"], validate=True), [],
            passphrase=request["password"].encode("utf-8"),
        ))
    except (ValueError, TypeError) as exception:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED') from exception
    if signer is None:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED')
    run_stage('identity', lambda: identity(signer.signing_cert, request["identity"]))
    now = datetime.now(timezone.utc)
    validity = signer.signing_cert['tbs_certificate']['validity']
    if now < validity['not_before'].native:
        raise SignatureFailure('SIGN_CERTIFICATE_NOT_YET_VALID')
    if now >= validity['not_after'].native:
        raise SignatureFailure('SIGN_CERTIFICATE_EXPIRED')
    validation = context(request['roots'], request['crls'])
    run_stage('chain', lambda: asyncio.run(CertificateValidator(signer.signing_cert, intermediate_certs=list(signer.cert_registry), validation_context=validation).async_validate_path()))
    metadata = signers.PdfSignatureMetadata(
        field_name="FirmaUEB", md_algorithm="sha256", certify=True,
        subfilter=SigSeedSubFilter.PADES,
        docmdp_permissions=MDPPerm.NO_CHANGES,
        validation_context=validation,
        embed_validation_info=True,
        dss_settings=DSSContentSettings(include_vri=False, placement=SigDSSPlacementPreference.TOGETHER_WITH_SIGNATURE),
    )
    with open(request["original"], "rb") as source, open(request["output"], "wb") as output:
        run_stage('pdf_sign', lambda: signers.sign_pdf(IncrementalPdfFileWriter(source), metadata, signer=signer, output=output))
    return run_stage('pdf_verify', lambda: verify(request["output"], request["original"], request["identity"], request["roots"], request["crls"]))


def main():
    logging.disable(logging.CRITICAL)
    try:
        request = json.load(sys.stdin)
        if request["action"] == "inspect_trust":
            evidence = inspect_trust(request["roots"], request["crls"])
        elif request["action"] == "refresh_securitydata":
            evidence = refresh_trust(request["output"])
        elif request["action"] == "sign":
            evidence = sign(request)
        elif request["action"] == "inspect_external_signature":
            evidence = run_stage('pdf_verify', lambda: inspect_external_signature(request['signed'], request['original'], request['identity']))
        else:
            evidence = verify(request["signed"], request["original"], request["identity"], request["roots"], request["crls"])
        print(json.dumps({"ok": True, "evidence": evidence}))
    except Exception as exception:
        # Do not print certificate contents, passwords, paths or exception frames.
        print(json.dumps({"ok": False, "error_code": failure_code(exception), "exception_type": type(exception).__name__, "stage": getattr(exception, 'signing_stage', ''), "identity_comparison": getattr(exception, 'identity_comparison', None), "identity_structure": getattr(exception, 'identity_structure', None), "error": "No se pudo completar la firma verificable."}))
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
