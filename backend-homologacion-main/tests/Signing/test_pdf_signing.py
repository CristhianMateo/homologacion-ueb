import base64
import hashlib
import importlib.util
import io
import json
import tempfile
import sys
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path

from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import rsa
from cryptography.hazmat.primitives.serialization import pkcs12
from cryptography.x509.oid import NameOID
from pyhanko.pdf_utils import generic
from pyhanko.pdf_utils.writer import PdfFileWriter, PageObject

sys.path.insert(0, str(Path(__file__).parents[2] / "resources/signing"))
SPEC = importlib.util.spec_from_file_location("pdf_signing", Path(__file__).parents[2] / "resources/signing/pdf_signing.py")
worker = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(worker)


class PdfSigningTest(unittest.TestCase):
    def test_two_visible_signatures_cover_the_same_report(self):
        pdf = PdfFileWriter()
        for _ in range(2):
            contents = pdf.add_object(generic.StreamObject(stream_data=b''))
            pdf.insert_page(PageObject(contents=contents, media_box=(0, 0, 595, 842)))
        with (self.path / 'original.pdf').open('wb') as original:
            pdf.write(original)
        request = self.request()
        request.update({'position': {'pagina': 1, 'x1': 40, 'y1': 50, 'x2': 300, 'y2': 110}, 'second_position': {'pagina': 2, 'x1': 40, 'y1': 200, 'x2': 300, 'y2': 260}, 'verification_url': 'https://example.test/verify'})
        evidence = worker.sign_registered(request)
        self.assertEqual(2, evidence['signature_count'])
        self.assertTrue(evidence['cryptographic_valid'])
        from pyhanko.pdf_utils.reader import PdfFileReader
        with (self.path / 'signed.pdf').open('rb') as source:
            signatures = PdfFileReader(source).embedded_regular_signatures
            self.assertEqual(2, len(signatures))
            self.assertTrue(all('/AP' in s.sig_field for s in signatures))
            self.assertNotEqual(signatures[0].sig_field.raw_get('/P').reference, signatures[1].sig_field.raw_get('/P').reference)
        signed = self.path / 'signed.pdf'
        signed.write_bytes(signed.read_bytes() + b'\ncorrupt')
        with self.assertRaises(Exception):
            worker.verify_registered({**request, 'signed': str(signed)})

    def setUp(self):
        self.directory = tempfile.TemporaryDirectory(prefix="ueb-signing-test-")
        self.addCleanup(self.directory.cleanup)
        self.path = Path(self.directory.name)
        self.now = datetime.now(timezone.utc)
        self.root_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        self.root_name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, "UEB TEST ROOT ONLY")])
        self.root = (
            x509.CertificateBuilder().subject_name(self.root_name).issuer_name(self.root_name)
            .public_key(self.root_key.public_key()).serial_number(1)
            .not_valid_before(self.now - timedelta(days=1)).not_valid_after(self.now + timedelta(days=30))
            .add_extension(x509.BasicConstraints(ca=True, path_length=None), critical=True)
            .add_extension(x509.KeyUsage(True, False, False, False, False, True, True, False, False), critical=True)
            .add_extension(x509.SubjectKeyIdentifier.from_public_key(self.root_key.public_key()), False)
            .sign(self.root_key, hashes.SHA256())
        )
        (self.path / "root.pem").write_bytes(self.root.public_bytes(serialization.Encoding.PEM))
        self.leaf_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        self.leaf = self.certificate()
        self.crl()
        pdf = PdfFileWriter()
        contents = pdf.add_object(generic.StreamObject(stream_data=b""))
        pdf.insert_page(PageObject(contents=contents, media_box=(0, 0, 595, 842)))
        with (self.path / "original.pdf").open("wb") as output:
            pdf.write(output)

    def certificate(self, expired=False, identity="PASSPORT001", securitydata_identity=None, securitydata_location='extension', alternative_securitydata_identity=None, identity_oid='1.3.6.1.4.1.37746.3.1'):
        subject = [x509.NameAttribute(NameOID.COMMON_NAME, "TEST SIGNER")]
        if identity is not None:
            subject.append(x509.NameAttribute(NameOID.SERIAL_NUMBER, identity))
        oid = x509.ObjectIdentifier(identity_oid)
        if securitydata_identity is not None and securitydata_location == 'subject':
            subject.append(x509.NameAttribute(oid, securitydata_identity))
        builder = (
            x509.CertificateBuilder()
            .subject_name(x509.Name(subject))
            .issuer_name(self.root_name).public_key(self.leaf_key.public_key()).serial_number(2)
            .not_valid_before(self.now - timedelta(days=3))
            .not_valid_after(self.now + timedelta(days=-1 if expired else 10))
            .add_extension(x509.BasicConstraints(ca=False, path_length=None), True)
            .add_extension(x509.KeyUsage(True, True, False, False, False, False, False, False, False), True)
            .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(self.root_key.public_key()), False)
        )
        if securitydata_identity is not None:
            from asn1crypto import core
            if securitydata_location == 'extension':
                builder = builder.add_extension(x509.UnrecognizedExtension(oid, core.UTF8String(securitydata_identity).dump()), False)
            elif securitydata_location == 'other_name':
                builder = builder.add_extension(x509.SubjectAlternativeName([x509.OtherName(oid, core.UTF8String(securitydata_identity).dump())]), False)
            elif securitydata_location == 'directory_name':
                builder = builder.add_extension(x509.SubjectAlternativeName([x509.DirectoryName(x509.Name([x509.NameAttribute(oid, securitydata_identity)]))]), False)
        if alternative_securitydata_identity is not None:
            from asn1crypto import core
            builder = builder.add_extension(x509.SubjectAlternativeName([x509.OtherName(oid, core.UTF8String(alternative_securitydata_identity).dump())]), False)
        return builder.sign(self.root_key, hashes.SHA256())

    def crl(self, revoked=False, expired=False):
        builder = x509.CertificateRevocationListBuilder().issuer_name(self.root_name)
        builder = builder.last_update(self.now - timedelta(days=2)).next_update(self.now + timedelta(days=-1 if expired else 7))
        builder = builder.add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(self.root_key.public_key()), False)
        if revoked:
            builder = builder.add_revoked_certificate(x509.RevokedCertificateBuilder().serial_number(2).revocation_date(self.now - timedelta(days=1)).build())
        (self.path / "revocations.crl").write_bytes(builder.sign(self.root_key, hashes.SHA256()).public_bytes(serialization.Encoding.DER))

    def request(self):
        p12 = pkcs12.serialize_key_and_certificates(b"test-only", self.leaf_key, self.leaf, [self.root], serialization.BestAvailableEncryption(b"TestPassword!"))
        return {"action": "sign", "original": str(self.path / "original.pdf"), "output": str(self.path / "signed.pdf"), "identity": "PASSPORT001", "roots": str(self.path / "root.pem"), "crls": str(self.path / "revocations.crl"), "certificate": base64.b64encode(p12).decode(), "password": "TestPassword!"}

    def verify(self, expected="PASSPORT001"):
        return worker.verify(str(self.path / "signed.pdf"), str(self.path / "original.pdf"), expected, str(self.path / "root.pem"), str(self.path / "revocations.crl"))

    def test_real_pades_signature_validates_integrity_identity_and_revocation(self):
        evidence = worker.sign(self.request())
        self.assertEqual(hashlib.sha256((self.path / "signed.pdf").read_bytes()).hexdigest(), evidence["verified_hash"])
        self.assertEqual("validated-with-administrator-managed-crls", evidence["revocation"])
        self.assertEqual(evidence["certificate_fingerprint"], self.verify()["certificate_fingerprint"])

    def test_external_inspection_checks_pdf_and_identity_without_claiming_ca_trust(self):
        evidence = worker.sign(self.request())
        inspected = worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'PASSPORT001')
        self.assertEqual(evidence['certificate_fingerprint'], inspected['certificate_fingerprint'])
        self.assertEqual('2', inspected['certificate_serial'])
        self.assertFalse(inspected['trust_validated'])
        with self.assertRaises(ValueError):
            worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'OTHERPERSON')

    def test_external_inspection_rejects_content_changed_before_a_valid_signature(self):
        from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
        with (self.path / 'original.pdf').open('rb') as source:
            writer = IncrementalPdfFileWriter(source)
            page_ref = writer.root['/Pages']['/Kids'].raw_get(0)
            page = page_ref.get_object()
            page['/MediaBox'] = generic.ArrayObject([generic.NumberObject(n) for n in [0, 0, 594, 842]])
            writer.mark_update(page_ref)
            with (self.path / 'changed.pdf').open('wb') as output:
                writer.write(output)
        request = self.request()
        request['original'] = str(self.path / 'changed.pdf')
        worker.sign(request)
        with self.assertRaises(ValueError):
            worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'PASSPORT001')

    def test_external_inspection_accepts_an_approval_signature_with_a_visible_stamp(self):
        from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
        from pyhanko.sign import signers
        from pyhanko.sign.fields import SigFieldSpec, SigSeedSubFilter
        request = self.request()
        signer = signers.SimpleSigner.load_pkcs12_data(base64.b64decode(request['certificate']), other_certs=[], passphrase=b'TestPassword!')
        metadata = signers.PdfSignatureMetadata(field_name='Signature1', subfilter=SigSeedSubFilter.PADES)
        with (self.path / 'original.pdf').open('rb') as source, (self.path / 'signed.pdf').open('wb') as output:
            signers.sign_pdf(IncrementalPdfFileWriter(source), metadata, signer=signer, new_field_spec=SigFieldSpec('Signature1', box=(20, 20, 240, 80)), output=output)
        inspected = worker.inspect_external_signature(str(self.path / 'signed.pdf'), str(self.path / 'original.pdf'), 'PASSPORT001')
        self.assertEqual('2', inspected['certificate_serial'])
        self.assertFalse(inspected['trust_validated'])

    def test_another_person_cannot_use_the_signature(self):
        worker.sign(self.request())
        with self.assertRaises(ValueError):
            self.verify("OTHERPERSON")

    def test_modifying_signed_bytes_invalidates_signature(self):
        worker.sign(self.request())
        data = (self.path / "signed.pdf").read_bytes().replace(b"/MediaBox [ 0 0 595 842 ]", b"/MediaBox [ 0 0 594 842 ]")
        if data == (self.path / "signed.pdf").read_bytes():
            data = data.replace(b"/Type /Page", b"/Type /Pags", 1)
        (self.path / "signed.pdf").write_bytes(data)
        with self.assertRaises(Exception):
            self.verify()

    def test_securitydata_holder_identity_is_read_from_its_official_oid(self):
        self.leaf = self.certificate(identity='DEVICE0001', securitydata_identity='PASSPORT001')
        worker.sign(self.request())
        self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_securitydata_holder_oid_cannot_be_replaced_by_another_persons_serial(self):
        self.leaf = self.certificate(identity='PASSPORT001', securitydata_identity='OTHERPERSON')
        with self.assertRaises(ValueError):
            worker.sign(self.request())

    def test_securitydata_holder_oid_is_supported_in_subject_and_alternative_names(self):
        for location in ['subject', 'other_name', 'directory_name']:
            with self.subTest(location=location):
                self.leaf = self.certificate(identity='DEVICE0001', securitydata_identity='PASSPORT001', securitydata_location=location)
                worker.sign(self.request())
                self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_lazzate_holder_oid_signs_and_verifies_in_its_documented_locations(self):
        for location in ['extension', 'subject', 'other_name', 'directory_name']:
            with self.subTest(location=location):
                self.leaf = self.certificate(identity=None, securitydata_identity='PASSPORT001', securitydata_location=location, identity_oid='1.3.6.1.4.1.59382.3.1')
                worker.sign(self.request())
                self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_lazzate_repeated_matching_extension_and_alternative_name_are_supported(self):
        self.leaf = self.certificate(identity=None, securitydata_identity='PASSPORT001', alternative_securitydata_identity='PASSPORT001', identity_oid='1.3.6.1.4.1.59382.3.1')
        worker.sign(self.request())
        self.assertEqual(self.verify()['original_hash'], hashlib.sha256((self.path / 'original.pdf').read_bytes()).hexdigest())

    def test_lazzate_holder_cannot_be_replaced_with_another_persons_serial_number(self):
        self.leaf = self.certificate(identity='PASSPORT001', securitydata_identity='OTHERPERSON', identity_oid='1.3.6.1.4.1.59382.3.1')
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_MISMATCH')

    def test_an_unknown_oid_with_the_same_suffix_is_not_used_as_holder_identification(self):
        self.leaf = self.certificate(identity=None, securitydata_identity='PASSPORT001', identity_oid='1.3.6.1.4.1.99999.3.1')
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_UNREADABLE')

    def test_alternative_holder_id_overrides_matching_serial_of_another_person(self):
        for location in ['subject', 'other_name', 'directory_name']:
            with self.subTest(location=location):
                self.leaf = self.certificate(identity='PASSPORT001', securitydata_identity='OTHERPERSON', securitydata_location=location)
                with self.assertRaises(worker.SignatureFailure) as caught:
                    worker.sign(self.request())
                self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_MISMATCH')

    def test_identity_mismatch_diagnostic_only_exposes_masked_identifications(self):
        import contextlib
        from unittest.mock import patch
        self.leaf = self.certificate(identity='DEVICE0001', securitydata_identity='OTHERPERSON')
        output = io.StringIO()
        with patch.object(worker.sys, 'stdin', io.StringIO(json.dumps(self.request()))), contextlib.redirect_stdout(output):
            self.assertEqual(worker.main(), 1)
        diagnostic = json.loads(output.getvalue())
        self.assertEqual(diagnostic['identity_comparison'], {'account': '****T001', 'certificate': '****RSON', 'source': 'securitydata'})
        self.assertNotIn('OTHERPERSON', output.getvalue())
        self.assertNotIn('PASSPORT001', output.getvalue())

    def test_conflicting_securitydata_holder_fields_cannot_be_used_to_choose_an_identity(self):
        self.leaf = self.certificate(securitydata_identity='PASSPORT001', alternative_securitydata_identity='OTHERPERSON')
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_UNREADABLE')

    def test_unreadable_identity_diagnostic_contains_field_identifiers_without_personal_values(self):
        import contextlib
        from unittest.mock import patch
        self.leaf = self.certificate(securitydata_identity='PASSPORT001', alternative_securitydata_identity='OTHERPERSON')
        output = io.StringIO()
        with patch.object(worker.sys, 'stdin', io.StringIO(json.dumps(self.request()))), contextlib.redirect_stdout(output):
            self.assertEqual(worker.main(), 1)
        diagnostic = json.loads(output.getvalue())
        self.assertEqual(diagnostic['identity_structure']['reason'], 'conflicting')
        self.assertEqual(diagnostic['identity_structure']['alternative_oids'], ['1.3.6.1.4.1.37746.3.1'])
        for secret in ['PASSPORT001', 'OTHERPERSON', 'TEST SIGNER', 'TestPassword!']:
            self.assertNotIn(secret, output.getvalue())

    def test_certificate_without_identification_reports_missing_fields_and_cannot_sign(self):
        self.leaf = self.certificate(identity=None)
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(self.request())
        self.assertEqual(caught.exception.code, 'SIGN_IDENTITY_UNREADABLE')
        self.assertEqual(caught.exception.identity_structure['reason'], 'missing')

    def test_administrative_ca_and_revocation_bundles_are_cryptographically_inspected(self):
        evidence = worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))
        self.assertEqual(evidence['certificates'][0]['sha256'], self.root.fingerprint(hashes.SHA256()).hex())
        self.assertGreater(evidence['valid_until'], self.now.isoformat())

    def test_administrative_bundle_rejects_expired_revocation_data(self):
        self.crl(expired=True)
        with self.assertRaises(ValueError):
            worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))

    def test_signing_uses_intermediate_ca_without_treating_it_as_a_trust_anchor(self):
        issuer_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        issuer_name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, 'TEST INTERMEDIATE')])
        issuer = (x509.CertificateBuilder().subject_name(issuer_name).issuer_name(self.root_name)
                  .public_key(issuer_key.public_key()).serial_number(3)
                  .not_valid_before(self.now - timedelta(days=1)).not_valid_after(self.now + timedelta(days=20))
                  .add_extension(x509.BasicConstraints(ca=True, path_length=0), True)
                  .add_extension(x509.KeyUsage(True, False, False, False, False, True, True, False, False), True)
                  .add_extension(x509.SubjectKeyIdentifier.from_public_key(issuer_key.public_key()), False)
                  .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(self.root_key.public_key()), False)
                  .sign(self.root_key, hashes.SHA256()))
        self.leaf = (x509.CertificateBuilder().subject_name(self.leaf.subject).issuer_name(issuer_name)
                     .public_key(self.leaf_key.public_key()).serial_number(10)
                     .not_valid_before(self.now - timedelta(days=1)).not_valid_after(self.now + timedelta(days=10))
                     .add_extension(x509.BasicConstraints(ca=False, path_length=None), True)
                     .add_extension(x509.KeyUsage(True, True, False, False, False, False, False, False, False), True)
                     .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(issuer_key.public_key()), False)
                     .sign(issuer_key, hashes.SHA256()))
        revocations = (x509.CertificateRevocationListBuilder().issuer_name(issuer_name)
                       .last_update(self.now - timedelta(hours=1)).next_update(self.now + timedelta(days=1))
                       .add_extension(x509.AuthorityKeyIdentifier.from_issuer_public_key(issuer_key.public_key()), False)
                       .sign(issuer_key, hashes.SHA256()))
        (self.path / 'root.pem').write_bytes(self.root.public_bytes(serialization.Encoding.PEM) + issuer.public_bytes(serialization.Encoding.PEM))
        original_crl = x509.load_der_x509_crl((self.path / 'revocations.crl').read_bytes())
        (self.path / 'revocations.crl').write_bytes(original_crl.public_bytes(serialization.Encoding.PEM) + revocations.public_bytes(serialization.Encoding.PEM))
        worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))
        worker.sign(self.request())
        self.assertEqual(self.verify()['verified_hash'], hashlib.sha256((self.path / 'signed.pdf').read_bytes()).hexdigest())

        (self.path / 'revocations.crl').write_bytes(revocations.public_bytes(serialization.Encoding.PEM))
        with self.assertRaises(worker.TrustFailure) as caught:
            worker.inspect_trust(str(self.path / 'root.pem'), str(self.path / 'revocations.crl'))
        self.assertEqual(worker.failure_code(caught.exception), 'TRUST_INTERMEDIATE_REVOCATION_MISSING')

    def test_ldap_decoder_rejects_unbounded_and_truncated_values(self):
        from securitydata_trust import _parse
        for data in [b'\x30\x80', b'\x30\x84\x02\x00\x00\x00', b'\x30\x02a']:
            with self.subTest(data=data), self.assertRaises(ValueError):
                _parse(data)

    def test_appending_bytes_is_not_accepted_as_an_intact_document(self):
        worker.sign(self.request())
        with (self.path / "signed.pdf").open("ab") as output:
            output.write(b"\nUNSIGNED CONTENT\n")
        with self.assertRaises(ValueError):
            self.verify()

    def test_expired_certificate_cannot_sign(self):
        self.leaf = self.certificate(expired=True)
        with self.assertRaises(Exception):
            worker.sign(self.request())

    def test_revoked_certificate_cannot_sign(self):
        self.crl(revoked=True)
        with self.assertRaises(Exception):
            worker.sign(self.request())

    def test_outdated_revocation_data_cannot_sign(self):
        self.crl(expired=True)
        with self.assertRaises(Exception):
            worker.sign(self.request())

    def test_wrong_certificate_password_does_not_sign(self):
        request = self.request()
        request["password"] = "incorrect"
        with self.assertRaises(worker.SignatureFailure) as caught:
            worker.sign(request)
        self.assertEqual(worker.failure_code(caught.exception), 'SIGN_CERTIFICATE_OPEN_FAILED')

    def test_nested_securitydata_identity_encoding_is_supported(self):
        from asn1crypto import core
        self.assertEqual(worker.identity_text(core.OctetString(core.UTF8String('PASSPORT001').dump()).dump()), 'PASSPORT001')

    def test_diagnostic_output_excludes_exception_messages_and_passwords(self):
        import contextlib
        from unittest.mock import patch
        output = io.StringIO()
        with patch.object(worker.sys, 'stdin', io.StringIO('{"action":"sign","password":"SECRET-DO-NOT-LOG"}')), patch.object(worker, 'sign', side_effect=RuntimeError('SECRET-DO-NOT-LOG')), contextlib.redirect_stdout(output):
            self.assertEqual(worker.main(), 1)
        self.assertNotIn('SECRET-DO-NOT-LOG', output.getvalue())
        self.assertIn('RuntimeError', output.getvalue())

    def test_certificate_from_an_untrusted_authority_cannot_be_used(self):
        request = self.request()
        different_root = PdfSigningTest()
        different_root.setUp()
        try:
            request["roots"] = str(different_root.path / "root.pem")
            request["crls"] = str(different_root.path / "revocations.crl")
            with self.assertRaises(Exception):
                worker.sign(request)
        finally:
            different_root.doCleanups()

    def test_signature_cannot_be_associated_with_an_unrelated_original(self):
        worker.sign(self.request())
        (self.path / "original.pdf").write_bytes(b"%PDF-1.4 unrelated file")
        with self.assertRaises(ValueError):
            self.verify()


if __name__ == "__main__":
    unittest.main()
