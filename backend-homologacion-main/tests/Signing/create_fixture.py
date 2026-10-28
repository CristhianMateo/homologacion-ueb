"""Creates encrypted test credentials in the PHPUnit test's private directory."""
import sys
from pathlib import Path
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.serialization import pkcs12
from test_pdf_signing import PdfSigningTest

case = PdfSigningTest()
case.setUp()
try:
    if len(sys.argv) > 2:
        case.leaf = case.certificate(identity=sys.argv[2])
    if '--lazzate' in sys.argv:
        case.leaf = case.certificate(identity=None, securitydata_identity=sys.argv[2], alternative_securitydata_identity=sys.argv[2], identity_oid='1.3.6.1.4.1.59382.3.1')
    if '--no-identity' in sys.argv:
        case.leaf = case.certificate(identity=None)
    if '--multipage' in sys.argv:
        from pyhanko.pdf_utils.writer import PdfFileWriter, PageObject
        from pyhanko.pdf_utils import generic
        writer = PdfFileWriter()
        contents = writer.add_object(generic.StreamObject(stream_data=b''))
        for rotation in (0, 90):
            page = PageObject(contents=contents, media_box=(0, 0, 595, 842))
            page[generic.pdf_name('/Rotate')] = generic.NumberObject(rotation)
            writer.insert_page(page)
        with (case.path / 'original.pdf').open('wb') as output:
            writer.write(output)
    destination = Path(sys.argv[1])
    destination.mkdir(parents=True, exist_ok=True)
    for name in ["root.pem", "revocations.crl", "original.pdf"]:
        (destination / name).write_bytes((case.path / name).read_bytes())
    (destination / "test.p12").write_bytes(pkcs12.serialize_key_and_certificates(
        b"UEB-TEST-ONLY", case.leaf_key, case.leaf, [case.root], serialization.BestAvailableEncryption(b" TestPassword! " if "--spaces" in sys.argv else b"TestPassword!")
    ))
finally:
    case.doCleanups()
