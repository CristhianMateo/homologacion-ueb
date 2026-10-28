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
from pyhanko.sign.fields import SigFieldSpec
from pyhanko.stamp import QRStampStyle
from pyhanko.pdf_utils.text import TextBoxStyle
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


def inspect_external_signature(signed_path, original_path, expected=None, expected_count=1):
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
        if original_reader.embedded_regular_signatures or len(signatures) != expected_count:
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        signature = signatures[-1]
        if expected_count == 2:
            if {s.field_name for s in signatures} != {'FirmaUEB', 'FirmaUEB2'}:
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
            if signatures[0].signer_cert.dump() != signature.signer_cert.dump():
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
            first_status = validate_pdf_signature(signatures[0], ValidationContext(trust_roots=[], allow_fetching=False))
            if not first_status.intact or not first_status.valid or not first_status.docmdp_ok or first_status.coverage != SignatureCoverageLevel.ENTIRE_REVISION:
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
        if expected is not None:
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
        if permissions is not None and (not isinstance(permissions, generic.DictionaryObject) or set(permissions) != {'/DocMDP'} or permissions['/DocMDP'] is not signatures[0].sig_object):
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        rules = DEFAULT_DIFF_POLICY.global_rules
        policy = StandardDiffPolicy(global_rules=[CatalogModificationRule(ignored_keys=rules[0].ignored_keys | {'/Perms'}), *rules[1:]], form_rule=DEFAULT_DIFF_POLICY.form_rule)
        try:
            differences = policy.review_file(reader, base)
        except Exception as exception:
            raise SignatureFailure('SIGN_PDF_INTEGRITY') from exception
        if not isinstance(differences, DiffResult) or differences.modification_level > ModificationLevel.FORM_FILLING or not differences.changed_form_fields.issubset({s.field_name for s in signatures}):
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


def registered_signer(request):
    try:
        signer = signers.SimpleSigner.load_pkcs12_data(
            base64.b64decode(request['certificate'], validate=True), [],
            passphrase=request['password'].encode('utf-8'),
        )
    except (ValueError, TypeError) as exception:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED') from exception
    if signer is None:
        raise SignatureFailure('SIGN_CERTIFICATE_OPEN_FAILED')
    if request.get('identity') is not None:
        identity(signer.signing_cert, request['identity'])
    cert = x509.load_der_x509_certificate(signer.signing_cert.dump())
    now = datetime.now(timezone.utc)
    if cert.not_valid_before_utc > now:
        raise SignatureFailure('SIGN_CERTIFICATE_NOT_YET_VALID')
    if cert.not_valid_after_utc <= now:
        raise SignatureFailure('SIGN_CERTIFICATE_EXPIRED')
    return signer


def certificate_details(certificate):
    cert = x509.load_der_x509_certificate(certificate.dump())
    return {
        'titular': str(certificate.subject.native.get('common_name') or certificate.subject.human_friendly),
        'emisor': certificate.issuer.human_friendly,
        'serial': str(cert.serial_number),
        'huella_sha256': hashlib.sha256(certificate.dump()).hexdigest(),
        'valido_desde': cert.not_valid_before_utc.isoformat(),
        'valido_hasta': cert.not_valid_after_utc.isoformat(),
    }


def verify_registered(request):
    with open(request['signed'], 'rb') as source:
        count = len(PdfFileReader(source).embedded_regular_signatures)
    if count not in (1, 2):
        raise SignatureFailure('SIGN_PDF_INTEGRITY')
    evidence = inspect_external_signature(request['signed'], request['original'], request.get('identity'), count)
    with open(request['signed'], 'rb') as source:
        reader = PdfFileReader(source)
        signature = reader.embedded_regular_signatures[-1]
        if any('/AP' not in item.sig_field or len(item.sig_field.get('/Rect', [])) != 4 for item in reader.embedded_regular_signatures):
            raise SignatureFailure('SIGN_PDF_INTEGRITY')
        rectangle = signature.sig_field.get('/Rect', [])
        evidence['visible_stamp'] = bool(len(rectangle) == 4 and rectangle[2] > rectangle[0] and rectangle[3] > rectangle[1] and '/AP' in signature.sig_field)
        evidence['digest_algorithm'] = signature.md_algorithm
        evidence['certificate_details'] = certificate_details(signature.signer_cert)
        evidence['stamp_rectangle'] = [float(value) for value in rectangle]
        page_reference = signature.sig_field.raw_get('/P').reference
        evidence['stamp_page'] = next(index + 1 for index in range(int(reader.root['/Pages']['/Count'])) if reader.find_page_for_modification(index)[0].reference == page_reference)
        evidence['signature_count'] = count
    trusted = False
    if request.get('roots'):
        try:
            roots = list(load_certs_from_pemder([request['roots']]))
            with open(request['signed'], 'rb') as source:
                signature = PdfFileReader(source).embedded_regular_signatures[0]
                validation = ValidationContext(trust_roots=roots, allow_fetching=False, revocation_mode='soft-fail')
                status = validate_pdf_signature(signature, validation)
                trusted = bool(status.trusted and status.valid and status.intact)
        except Exception:
            trusted = False
    return {**evidence, 'provider': 'pyHanko-0.36.0-registered-certificate',
            'cryptographic_valid': True, 'trust_validated': trusted,
            'verification_status': 'valida' if trusted else 'certificado_no_reconocido',
            'revocation_checked': False}


def sign_registered(request):
    signer = run_stage('certificate', lambda: registered_signer(request))
    details = certificate_details(signer.signing_cert)
    second_position = request.get('second_position')
    metadata = signers.PdfSignatureMetadata(field_name='FirmaUEB', md_algorithm='sha512',
        subfilter=SigSeedSubFilter.PADES, certify=True, docmdp_permissions=MDPPerm.FILL_FORMS if second_position else MDPPerm.NO_CHANGES)
    style = QRStampStyle(stamp_text='Firmado electronicamente por:\n%(firmante)s\nFecha: %(ts)s',
        border_width=1, text_box_style=TextBoxStyle(font_size=7), qr_inner_size=32)
    with open(request['original'], 'rb') as source, open(request['output'], 'wb') as output:
        writer = IncrementalPdfFileWriter(source)
        def validate_position(position):
            page_index = int(position['pagina']) - 1
            if not 0 <= page_index < int(writer.root['/Pages']['/Count']):
                raise SignatureFailure('SIGN_POSITION_INVALID')
            page = writer.find_page_for_modification(page_index)[0].get_object()
            inherited = page
            while '/MediaBox' not in inherited and '/Parent' in inherited:
                inherited = inherited['/Parent']
            media = [float(value) for value in inherited['/MediaBox']]
            cropped = page
            while '/CropBox' not in cropped and '/Parent' in cropped:
                cropped = cropped['/Parent']
            crop = [float(value) for value in cropped.get('/CropBox', media)]
            bounds = (max(media[0], crop[0]), max(media[1], crop[1]), min(media[2], crop[2]), min(media[3], crop[3]))
            box = tuple(float(position[key]) for key in ('x1', 'y1', 'x2', 'y2'))
            if not (bounds[0] - 0.001 <= box[0] < box[2] <= bounds[2] + 0.001 and bounds[1] - 0.001 <= box[1] < box[3] <= bounds[3] + 0.001 and max(box[2] - box[0], box[3] - box[1]) >= 100 and min(box[2] - box[0], box[3] - box[1]) >= 32):
                raise SignatureFailure('SIGN_POSITION_INVALID')
            return page_index, (max(box[0], bounds[0]), max(box[1], bounds[1]), min(box[2], bounds[2]), min(box[3], bounds[3]))
        position = request['position']
        if second_position:
            from pyhanko.sign.fields import append_signature_field
            first_page, first_box = validate_position(position)
            second_page, second_box = validate_position(second_position)
            if first_page == second_page and first_box[0] < second_box[2] and second_box[0] < first_box[2] and first_box[1] < second_box[3] and second_box[1] < first_box[3]:
                raise SignatureFailure('SIGN_POSITION_INVALID')
            append_signature_field(writer, SigFieldSpec('FirmaUEB', on_page=first_page, box=first_box))
            append_signature_field(writer, SigFieldSpec('FirmaUEB2', on_page=second_page, box=second_box))
            first = io.BytesIO()
            pdf_signer = signers.PdfSigner(metadata, signer=signer, stamp_style=style)
            run_stage('pdf_sign', lambda: pdf_signer.sign_pdf(writer, output=first, appearance_text_params={'firmante': details['titular'], 'url': request['verification_url']}))
            first.seek(0)
            second_metadata = signers.PdfSignatureMetadata(field_name='FirmaUEB2', md_algorithm='sha512', subfilter=SigSeedSubFilter.PADES)
            second_signer = signers.PdfSigner(second_metadata, signer=signer, stamp_style=style)
            run_stage('pdf_sign', lambda: second_signer.sign_pdf(IncrementalPdfFileWriter(first), output=output, appearance_text_params={'firmante': details['titular'], 'url': request['verification_url']}))
            output.flush()
            evidence = run_stage('pdf_verify', lambda: verify_registered({**request, 'signed': request['output']}))
            if evidence['signature_count'] != 2:
                raise SignatureFailure('SIGN_PDF_INTEGRITY')
            return evidence
        page_index = int(position['pagina']) - 1
        if not 0 <= page_index < int(writer.root['/Pages']['/Count']):
            raise SignatureFailure('SIGN_POSITION_INVALID')
        try:
            page = writer.find_page_for_modification(page_index)[0].get_object()
        except (IndexError, ValueError) as exception:
            raise SignatureFailure('SIGN_POSITION_INVALID') from exception
        inherited = page
        while '/MediaBox' not in inherited and '/Parent' in inherited:
            inherited = inherited['/Parent']
        media = [float(value) for value in inherited['/MediaBox']]
        cropped = page
        while '/CropBox' not in cropped and '/Parent' in cropped:
            cropped = cropped['/Parent']
        crop = [float(value) for value in cropped.get('/CropBox', media)]
        bounds = (max(media[0], crop[0]), max(media[1], crop[1]), min(media[2], crop[2]), min(media[3], crop[3]))
        box = tuple(float(position[key]) for key in ('x1', 'y1', 'x2', 'y2'))
        if not (bounds[0] - 0.001 <= box[0] < box[2] <= bounds[2] + 0.001 and bounds[1] - 0.001 <= box[1] < box[3] <= bounds[3] + 0.001 and max(box[2] - box[0], box[3] - box[1]) >= 100 and min(box[2] - box[0], box[3] - box[1]) >= 32):
            raise SignatureFailure('SIGN_POSITION_INVALID')
        box = (max(box[0], bounds[0]), max(box[1], bounds[1]), min(box[2], bounds[2]), min(box[3], bounds[3]))
        pdf_signer = signers.PdfSigner(metadata, signer=signer, stamp_style=style,
            new_field_spec=SigFieldSpec(sig_field_name='FirmaUEB', on_page=page_index, box=box))
        run_stage('pdf_sign', lambda: pdf_signer.sign_pdf(writer, output=output,
            appearance_text_params={'firmante': details['titular'], 'url': request['verification_url']}))
    return run_stage('pdf_verify', lambda: verify_registered({**request, 'signed': request['output']}))


def main():
    logging.disable(logging.CRITICAL)
    try:
        request = json.load(sys.stdin)
        if request['action'] == 'inspect_certificate':
            evidence = run_stage('certificate', lambda: certificate_details(registered_signer(request).signing_cert))
        elif request['action'] == 'sign_registered':
            evidence = sign_registered(request)
        elif request['action'] == 'verify_registered':
            evidence = run_stage('pdf_verify', lambda: verify_registered(request))
        elif request["action"] == "inspect_trust":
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
