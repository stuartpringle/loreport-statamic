<?php

namespace LorePort\Statamic;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Where the API key comes from: LOREPORT_API_KEY in .env, or a key pasted
 * into the control panel (LorePort → Settings → Connect), which is stored
 * encrypted with the app key under storage/, outside git and the addon
 * settings file. A key in .env always wins.
 */
class Connection
{
    public static function path(): string
    {
        return storage_path('app/loreport/connection');
    }

    /** The stored key, read and decrypted once per request. */
    private static ?string $stored = null;

    public static function storedKey(): string
    {
        if (self::$stored !== null) {
            return self::$stored;
        }
        if (! is_file(self::path())) {
            return self::$stored = '';
        }

        try {
            return self::$stored = trim(Crypt::decryptString((string) file_get_contents(self::path())));
        } catch (DecryptException) {
            return self::$stored = ''; // The app key changed: connect again.
        }
    }

    public static function store(string $key): void
    {
        if (! is_dir(dirname(self::path()))) {
            mkdir(dirname(self::path()), 0775, true);
        }
        file_put_contents(self::path(), Crypt::encryptString(trim($key)));
        @chmod(self::path(), 0660);
        self::$stored = null;
    }

    public static function forget(): void
    {
        @unlink(self::path());
        self::$stored = null;
    }

    /** "env", "stored" or null. */
    public static function source(): ?string
    {
        if (trim((string) config('loreport.api_key')) !== '') {
            return 'env';
        }

        return self::storedKey() !== '' ? 'stored' : null;
    }

    public static function looksLikeKey(string $key): bool
    {
        return (bool) preg_match('/^lp_[A-Za-z0-9]{20,100}$/', trim($key));
    }
}
