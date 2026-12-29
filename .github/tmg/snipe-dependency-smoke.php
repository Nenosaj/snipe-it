<?php

require '/var/www/html/vendor/autoload.php';

use App\Models\Labels\Label;
use OneLogin\Saml2\Utils;

$a4 = Label::fromFormat('A4', 'P', 'mm', 1);
$fallback = Label::fromFormat('unsupported-format', 'P', 'mm', 1);
if ($a4->width !== 210.0 || $a4->height !== 297.0 || $fallback != $a4) {
    throw new RuntimeException('Unexpected asset-label dimensions.');
}

$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetFont('helvetica', '', 10);
$pdf->AddPage();
$pdf->Cell(0, 8, 'Synthetic asset label');
$pdf->write1DBarcode('ASSET-FIXTURE-001', 'C128', 10, 25, 50, 10);
$pdf->write2DBarcode('https://asset.example.invalid/1', 'QRCODE,H', 70, 25, 15, 15);
$pdf->writeHTML('<p>Synthetic checkout acceptance</p>');
$document = $pdf->Output('fixture.pdf', 'S');
if (! str_starts_with($document, '%PDF-') || strlen($document) < 1000) {
    throw new RuntimeException('The PDF fixture did not render.');
}

$options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
$key = openssl_pkey_new($options);
$request = openssl_csr_new(['commonName' => 'saml-fixture.invalid'], $key, $options);
$certificate = openssl_csr_sign($request, null, $key, 1, $options);
if (! $certificate || ! openssl_pkey_export($key, $keyPem) || ! openssl_x509_export($certificate, $certificatePem)) {
    throw new RuntimeException('The SAML fixture could not create disposable credentials.');
}

$metadata = '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" ID="_fixture" entityID="https://saml-fixture.invalid/metadata"/>';
$signed = Utils::addSign($metadata, $keyPem, $certificatePem);
if (! Utils::validateSign($signed, $certificatePem)) {
    throw new RuntimeException('SAML metadata signing and validation failed.');
}

echo "PDF, label formatting, barcodes and SAML metadata checks passed.\n";
