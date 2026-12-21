<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Tests for Updater::isValidSha512RsaSignature()
 *
 * The streaming verification must accept exactly the signatures that
 * openssl_verify(..., OPENSSL_ALGO_SHA512) accepts, and it must work for files
 * that are larger than the PHP memory limit.
 *
 * Usage: php tests/signatureVerification.php
 */

require_once __DIR__ . '/../lib/Updater.php';

// Creating the test signatures needs the test files in memory. The memory
// limit is lowered again for the large file check below.
ini_set('memory_limit', '-1');

$verify = new ReflectionMethod(\NC\Updater\Updater::class, 'isValidSha512RsaSignature');

$failures = 0;

function check(string $description, bool $condition): void {
	global $failures;
	echo ($condition ? '✓ ' : '✗ ') . $description . PHP_EOL;
	if (!$condition) {
		$failures++;
	}
}

/**
 * @return array{0: OpenSSLAsymmetricKey, 1: string} private key and PEM encoded self-signed certificate
 */
function createKeyAndCertificate(int $bits = 2048): array {
	$privateKey = openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
	$csr = openssl_csr_new(['commonName' => 'updater test'], $privateKey, ['digest_alg' => 'sha256']);
	$certificate = openssl_csr_sign($csr, null, $privateKey, 1, ['digest_alg' => 'sha256']);
	openssl_x509_export($certificate, $certificatePem);
	return [$privateKey, $certificatePem];
}

function writeRandomFile(string $path, int $size): void {
	$handle = fopen($path, 'wb');
	$chunkSize = 1024 * 1024;
	for ($written = 0; $written < $size; $written += $chunkSize) {
		fwrite($handle, random_bytes(min($chunkSize, $size - $written)));
	}
	fclose($handle);
}

$tempDir = sys_get_temp_dir() . '/updater-signature-test-' . bin2hex(random_bytes(4));
mkdir($tempDir);
$file = $tempDir . '/archive.zip';

try {
	[$privateKey, $certificate] = createKeyAndCertificate();
	[$otherPrivateKey] = createKeyAndCertificate();

	writeRandomFile($file, 3 * 1024 * 1024 + 17);
	openssl_sign(file_get_contents($file), $signature, $privateKey, OPENSSL_ALGO_SHA512);

	// Valid signature
	check('accepts a valid signature', $verify->invoke(null, $file, $signature, $certificate) === true);
	check('openssl_verify() agrees on the valid signature', openssl_verify(file_get_contents($file), $signature, $certificate, OPENSSL_ALGO_SHA512) === 1);

	// Modified file
	$originalContent = file_get_contents($file);
	file_put_contents($file, $originalContent . "\0");
	check('rejects a file with an appended byte', $verify->invoke(null, $file, $signature, $certificate) === false);
	$modifiedContent = $originalContent;
	$modifiedContent[1000] = chr(ord($modifiedContent[1000]) ^ 0x01);
	file_put_contents($file, $modifiedContent);
	check('rejects a file with a flipped bit', $verify->invoke(null, $file, $signature, $certificate) === false);
	file_put_contents($file, substr($originalContent, 0, -1));
	check('rejects a truncated file', $verify->invoke(null, $file, $signature, $certificate) === false);
	file_put_contents($file, $originalContent);

	// Modified or wrong signature
	$modifiedSignature = $signature;
	$modifiedSignature[10] = chr(ord($modifiedSignature[10]) ^ 0x01);
	check('rejects a modified signature', $verify->invoke(null, $file, $modifiedSignature, $certificate) === false);
	check('rejects an empty signature', $verify->invoke(null, $file, '', $certificate) === false);
	check('rejects a truncated signature', $verify->invoke(null, $file, substr($signature, 0, -1), $certificate) === false);

	openssl_sign($originalContent, $otherKeySignature, $otherPrivateKey, OPENSSL_ALGO_SHA512);
	check('rejects a signature made with another key', $verify->invoke(null, $file, $otherKeySignature, $certificate) === false);

	openssl_sign($originalContent, $sha256Signature, $privateKey, OPENSSL_ALGO_SHA256);
	check('rejects a valid signature that uses SHA-256 instead of SHA-512', $verify->invoke(null, $file, $sha256Signature, $certificate) === false);

	// A raw SHA-512 digest without DigestInfo, "signed" with the private key
	openssl_private_encrypt(hash('sha512', $originalContent, true), $rawDigestSignature, $privateKey, OPENSSL_PKCS1_PADDING);
	check('rejects a signature over the raw digest without DigestInfo', $verify->invoke(null, $file, $rawDigestSignature, $certificate) === false);

	// Other key sizes
	[$largePrivateKey, $largeCertificate] = createKeyAndCertificate(4096);
	openssl_sign($originalContent, $largeKeySignature, $largePrivateKey, OPENSSL_ALGO_SHA512);
	check('accepts a valid signature made with a 4096 bit key', $verify->invoke(null, $file, $largeKeySignature, $largeCertificate) === true);

	// Invalid certificate
	$threwException = false;
	try {
		$verify->invoke(null, $file, $signature, 'not a certificate');
	} catch (\Exception $e) {
		$threwException = true;
	}
	check('throws an exception for an invalid certificate', $threwException);

	// Large file with a low memory limit. Creating the signature with
	// openssl_sign() needs the whole file in memory, so this happens before
	// the memory limit is lowered.
	unset($originalContent, $modifiedContent);
	writeRandomFile($file, 128 * 1024 * 1024);
	$largeFileContent = file_get_contents($file);
	openssl_sign($largeFileContent, $largeFileSignature, $privateKey, OPENSSL_ALGO_SHA512);
	unset($largeFileContent);

	check('lowers memory_limit to 32M', ini_set('memory_limit', '32M') !== false);
	memory_reset_peak_usage();
	$memoryBefore = memory_get_usage();
	check('accepts a valid signature of a 128 MB file with memory_limit=32M', $verify->invoke(null, $file, $largeFileSignature, $certificate) === true);
	check('uses less than 1 MB additional memory for a 128 MB file', memory_get_peak_usage() - $memoryBefore < 1024 * 1024);
} finally {
	@unlink($file);
	@rmdir($tempDir);
}

if ($failures > 0) {
	echo PHP_EOL . $failures . ' check(s) failed' . PHP_EOL;
	exit(1);
}

echo PHP_EOL . 'All checks passed' . PHP_EOL;
