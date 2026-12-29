<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class SecretVault
{
    private string $encKey;
    private string $macKey;

    public function __construct(?string $masterB64 = null)
    {
        $masterB64 ??= (string) config('kriukarta.vault_key');
        $master = base64_decode($masterB64, true);
        if ($master === false || strlen($master) !== 32) {
            throw new RuntimeException('VAULT_KEY_INVALID');
        }
        $this->encKey = hash_hkdf('sha256', $master, 32, 'kriukarta-vault-enc-v1');
        $this->macKey = hash_hkdf('sha256', $master, 32, 'kriukarta-vault-mac-v1');
    }

    public function encrypt(string $plain, string $keyId): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->encKey, OPENSSL_RAW_DATA, $iv, $tag, $keyId, 16);
        if ($cipher === false) {
            throw new RuntimeException('VAULT_ENCRYPT_FAILED');
        }

        return base64_encode($iv.$tag.$cipher);
    }

    public function decrypt(string $ciphertext, string $keyId): string
    {
        $raw = base64_decode($ciphertext, true);
        if ($raw === false || strlen($raw) < 29) {
            throw new RuntimeException('VAULT_DECRYPT_FAILED');
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->encKey, OPENSSL_RAW_DATA, $iv, $tag, $keyId);
        if ($plain === false) {
            throw new RuntimeException('VAULT_DECRYPT_FAILED');
        }

        return $plain;
    }

    public function fingerprint(string $plain): string
    {
        return hash_hmac('sha256', $plain, $this->macKey);
    }

    public static function suffix(string $plain): string
    {
        return mb_substr($plain, -4);
    }
}
