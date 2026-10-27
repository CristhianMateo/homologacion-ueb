"""Public Security Data CA-2 revocation retrieval; no signer data is transmitted."""
import socket
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

from asn1crypto import pem
from cryptography import x509
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.serialization import Encoding

MAXIMUM = 16 * 1024 * 1024
ROOT_SHA256 = "503b5960fa8cc58f3367642a911fd8f8277e474d6891637fe56ca2a69f069cbd"
ROOT_DN = "CN=AUTORIDAD DE CERTIFICACION RAIZ CA-2 SECURITY DATA,OU=ENTIDAD DE CERTIFICACION DE INFORMACION,O=SECURITY DATA S.A. 2,C=EC"


class TrustFailure(ValueError):
    def __init__(self, code):
        self.code = code
        super().__init__(code)


def _tlv(tag, value):
    size = len(value)
    count = (size.bit_length() + 7) // 8
    length = bytes([size]) if size < 128 else bytes([0x80 + count]) + size.to_bytes(count, "big")
    return bytes([tag]) + length + value


def _parse(data):
    if len(data) < 2:
        raise ValueError("Truncated LDAP value")
    tag, size, offset = data[0], data[1], 2
    if size & 128:
        count = size & 127
        if count == 0 or count > 4 or len(data) < offset + count:
            raise ValueError("Invalid LDAP length")
        size = int.from_bytes(data[offset:offset + count], "big")
        offset += count
    if size > MAXIMUM or len(data) < offset + size:
        raise ValueError("Invalid LDAP size")
    return tag, data[offset:offset + size], data[offset + size:]


def _read_exact(connection, size):
    if size > MAXIMUM:
        raise ValueError("Oversized LDAP message")
    data = bytearray()
    while len(data) < size:
        chunk = connection.recv(size - len(data))
        if not chunk:
            raise ValueError("Truncated LDAP response")
        data.extend(chunk)
    return bytes(data)


def _read_message(connection):
    header = _read_exact(connection, 2)
    size = header[1]
    if size & 128:
        count = size & 127
        if count == 0 or count > 4:
            raise ValueError("Invalid LDAP header")
        length = _read_exact(connection, count)
        header += length
        size = int.from_bytes(length, "big")
    return header + _read_exact(connection, size)


def root_crl():
    # The issuer publishes its root ARL through this exact public LDAP endpoint.
    with socket.create_connection(("ldapsdca2.securitydata.net.ec", 389), timeout=10) as connection:
        bind = _tlv(2, b"\x03") + _tlv(4, b"") + _tlv(0x80, b"")
        connection.sendall(_tlv(0x30, _tlv(2, b"\x01") + _tlv(0x60, bind)))
        _, message, _ = _parse(_read_message(connection))
        _, _, operation = _parse(message)
        tag, result, _ = _parse(operation)
        code, status, _ = _parse(result)
        if tag != 0x61 or code != 10 or status != b"\x00":
            raise ValueError("Anonymous LDAP bind failed")
        query = (_tlv(4, ROOT_DN.encode()) + _tlv(10, b"\x00") + _tlv(10, b"\x00")
                 + _tlv(2, b"\x01") + _tlv(2, b"\x0a") + _tlv(1, b"\x00")
                 + _tlv(0x87, b"objectClass") + _tlv(0x30, _tlv(4, b"authorityRevocationList")))
        connection.sendall(_tlv(0x30, _tlv(2, b"\x02") + _tlv(0x63, query)))
        for _ in range(4):
            _, message, _ = _parse(_read_message(connection))
            _, _, operation = _parse(message)
            tag, entry, _ = _parse(operation)
            if tag == 0x65:
                break
            if tag != 0x64:
                raise ValueError("Unexpected LDAP response")
            _, _, attributes = _parse(entry)
            _, attributes, _ = _parse(attributes)
            while attributes:
                _, attribute, attributes = _parse(attributes)
                _, name, values = _parse(attribute)
                _, values, _ = _parse(values)
                if name.lower().split(b";")[0] == b"authorityrevocationlist":
                    tag, data, _ = _parse(values)
                    if tag == 4:
                        return data
        raise ValueError("Root revocation list unavailable")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, response, code, message, headers, new_url):
        raise ValueError("Unexpected issuer redirect")


def leaf_crl():
    opener = urllib.request.build_opener(NoRedirect())
    for url in ["http://crl1.securitydata.net.ec/subca2crl1/crlfile.crl", "http://crl2.securitydata.net.ec/subca2crl2/crlfile.crl"]:
        try:
            with opener.open(url, timeout=10) as response:
                data = response.read(MAXIMUM + 1)
                if len(data) > MAXIMUM:
                    raise ValueError("Oversized revocation list")
                return data
        except (OSError, ValueError):
            continue
    raise ValueError("Issuer revocation list unavailable")


def inspect(roots_path, crls_path):
    raw = Path(roots_path).read_bytes()
    if b"PRIVATE KEY" in raw.upper():
        raise ValueError("Private material is not a trust anchor")
    certificates = x509.load_pem_x509_certificates(raw) if pem.detect(raw) else [x509.load_der_x509_certificate(raw)]
    if not certificates or len(certificates) > 32:
        raise ValueError("Invalid CA bundle")
    now = datetime.now(timezone.utc)
    for certificate in certificates:
        if not certificate.extensions.get_extension_for_class(x509.BasicConstraints).value.ca:
            raise ValueError("Only CA certificates may be configured")
        if not certificate.not_valid_before_utc <= now < certificate.not_valid_after_utc:
            raise ValueError("CA certificate outside validity period")
        issuers = [candidate for candidate in certificates if candidate.subject == certificate.issuer]
        if not any(_issued_by(certificate, issuer) for issuer in issuers):
            raise ValueError("Incomplete or invalid CA chain")
    raw = Path(crls_path).read_bytes()
    lists = [x509.load_der_x509_crl(data) for label, _, data in pem.unarmor(raw, multiple=True) if label == "X509 CRL"] if pem.detect(raw) else [x509.load_der_x509_crl(raw)]
    if not lists or len(lists) > 64:
        raise ValueError("Invalid revocation bundle")
    for revocations in lists:
        issuers = [certificate for certificate in certificates if certificate.subject == revocations.issuer]
        if not any(revocations.is_signature_valid(issuer.public_key()) for issuer in issuers):
            raise ValueError("Revocation signature does not match a configured CA")
        if not revocations.last_update_utc <= now < (revocations.next_update_utc or now):
            raise ValueError("Revocation information outside validity period")
        for certificate in certificates:
            if certificate.subject != certificate.issuer and certificate.issuer == revocations.issuer and revocations.get_revoked_certificate_by_serial_number(certificate.serial_number):
                raise ValueError("A configured intermediate CA is revoked")
    for certificate in certificates:
        if certificate.subject != certificate.issuer and not any(item.issuer == certificate.issuer for item in lists):
            raise TrustFailure('TRUST_INTERMEDIATE_REVOCATION_MISSING')
    return {"certificates": [{"subject": c.subject.rfc4514_string(), "sha256": c.fingerprint(hashes.SHA256()).hex(), "expires_at": c.not_valid_after_utc.isoformat()} for c in certificates], "valid_until": min([c.next_update_utc for c in lists] + [c.not_valid_after_utc for c in certificates]).isoformat()}


def _issued_by(certificate, issuer):
    try:
        certificate.verify_directly_issued_by(issuer)
        return True
    except Exception:
        return False


def refresh(output_path):
    bundle = Path(__file__).parent / "trust/securitydata-ca2.pem"
    certificates = x509.load_pem_x509_certificates(bundle.read_bytes())
    roots = [c for c in certificates if c.subject == c.issuer]
    if len(roots) != 1 or roots[0].fingerprint(hashes.SHA256()).hex() != ROOT_SHA256:
        raise ValueError("Unexpected Security Data trust anchor")
    data = []
    for value in [root_crl(), leaf_crl()]:
        item = x509.load_pem_x509_crl(value) if pem.detect(value) else x509.load_der_x509_crl(value)
        data.append(item.public_bytes(Encoding.PEM))
    Path(output_path).write_bytes(b"".join(data))
    return inspect(str(bundle), output_path)
