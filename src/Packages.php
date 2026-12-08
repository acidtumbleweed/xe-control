<?php

namespace XeControl;

/**
 * The distribution's packages for a PHP and its extensions, as a command to copy into a terminal (xe-control never
 * runs sudo). Debian/Ubuntu name them php8.3-<x> (one package for several extensions), Fedora php-<x>, Arch php-<x>
 * for the few that are separate (the rest come with php and are switched on in /etc/php/php.ini), openSUSE php8-<x>.
 */
final class Packages
{
    /** /etc/os-release, for tests. */
    public static string $osRelease = '/etc/os-release';

    /** Extensions every PHP package already has (nothing to install). */
    private const BUILT_IN = ['core', 'date', 'filter', 'hash', 'json', 'pcre', 'random', 'reflection', 'spl', 'standard', 'libxml', 'openssl', 'zlib'];

    /** Debian/Ubuntu: extension => package suffix (null = in php-common / php-cli). */
    private const DEBIAN = [
        'pdo_pgsql' => 'pgsql', 'pgsql' => 'pgsql', 'pdo_sqlite' => 'sqlite3', 'sqlite3' => 'sqlite3', 'pdo_mysql' => 'mysql',
        'mysqli' => 'mysql', 'mysqlnd' => 'mysql', 'dom' => 'xml', 'simplexml' => 'xml', 'xml' => 'xml', 'xmlreader' => 'xml',
        'xmlwriter' => 'xml', 'xsl' => 'xml', 'mbstring' => 'mbstring', 'gd' => 'gd', 'intl' => 'intl', 'curl' => 'curl',
        'zip' => 'zip', 'bcmath' => 'bcmath', 'gmp' => 'gmp', 'soap' => 'soap', 'ldap' => 'ldap', 'imagick' => 'imagick',
        'redis' => 'redis', 'apcu' => 'apcu', 'memcached' => 'memcached', 'xdebug' => 'xdebug', 'bz2' => 'bz2',
        'opcache' => 'opcache', 'readline' => 'readline', 'imap' => 'imap', 'tidy' => 'tidy', 'snmp' => 'snmp',
        'pdo' => null, 'ctype' => null, 'tokenizer' => null, 'fileinfo' => null, 'iconv' => null, 'phar' => null,
        'posix' => null, 'sockets' => null, 'exif' => null, 'ffi' => null, 'ftp' => null, 'gettext' => null,
        'calendar' => null, 'shmop' => null, 'sodium' => null, 'sysvmsg' => null, 'sysvsem' => null, 'sysvshm' => null,
    ];

    /** Fedora: extension => package (null = in php-common / php-cli). */
    private const FEDORA = [
        'pdo_pgsql' => 'php-pgsql', 'pgsql' => 'php-pgsql', 'pdo' => 'php-pdo', 'pdo_sqlite' => 'php-pdo', 'sqlite3' => 'php-pdo',
        'pdo_mysql' => 'php-mysqlnd', 'mysqli' => 'php-mysqlnd', 'mysqlnd' => 'php-mysqlnd', 'dom' => 'php-xml',
        'simplexml' => 'php-xml', 'xml' => 'php-xml', 'xmlreader' => 'php-xml', 'xmlwriter' => 'php-xml', 'xsl' => 'php-xml',
        'mbstring' => 'php-mbstring', 'gd' => 'php-gd', 'intl' => 'php-intl', 'zip' => 'php-pecl-zip', 'bcmath' => 'php-bcmath',
        'gmp' => 'php-gmp', 'soap' => 'php-soap', 'ldap' => 'php-ldap', 'imagick' => 'php-pecl-imagick', 'redis' => 'php-pecl-redis5',
        'apcu' => 'php-pecl-apcu', 'xdebug' => 'php-pecl-xdebug3', 'opcache' => 'php-opcache', 'sodium' => 'php-sodium',
        'posix' => 'php-process', 'sysvmsg' => 'php-process', 'sysvsem' => 'php-process', 'sysvshm' => 'php-process',
        'ffi' => 'php-ffi', 'tidy' => 'php-tidy', 'snmp' => 'php-snmp',
        'ctype' => null, 'tokenizer' => null, 'fileinfo' => null, 'iconv' => null, 'phar' => null, 'curl' => null,
        'sockets' => null, 'exif' => null, 'ftp' => null, 'gettext' => null, 'calendar' => null, 'shmop' => null, 'bz2' => null,
    ];

    /** Arch: the extensions packaged on their own; every other one comes with php (switched on in php.ini). */
    private const ARCH = ['gd' => 'php-gd', 'intl' => 'php-intl', 'pdo_pgsql' => 'php-pgsql', 'pgsql' => 'php-pgsql',
        'pdo_sqlite' => 'php-sqlite', 'sqlite3' => 'php-sqlite', 'sodium' => 'php-sodium', 'imagick' => 'php-imagick',
        'redis' => 'php-redis', 'apcu' => 'php-apcu', 'xsl' => 'php-xsl', 'tidy' => 'php-tidy', 'snmp' => 'php-snmp',
        'xdebug' => 'xdebug', 'pdo_odbc' => 'php-odbc', 'odbc' => 'php-odbc'];

    /** debian | fedora | arch | suse, or null when it's none of those. */
    public static function Family(): ?string
    {
        $text = (string)@file_get_contents(self::$osRelease);
        $ids = [];
        foreach (['ID', 'ID_LIKE'] as $key)
            if (preg_match('~^' . $key . '="?([^"\n]*)"?$~m', $text, $m))
                array_push($ids, ...preg_split('~\s+~', strtolower(trim($m[1]))));
        foreach (['debian' => ['debian', 'ubuntu'], 'fedora' => ['fedora', 'rhel', 'centos'], 'arch' => ['arch'], 'suse' => ['suse', 'opensuse']] as $family => $names)
            foreach ($ids as $id)
                if (in_array($id, $names, true) || ($family === 'suse' && str_starts_with($id, 'opensuse')))
                    return $family;
        return null;
    }

    /**
     * What to type to get PHP $minor (e.g. "8.3"; null = the distribution's own) with $extensions:
     * ['command' => 'sudo apt install …' | null, 'ini' => [extensions to switch on in php.ini (Arch)], 'family' => …].
     */
    public static function For(array $extensions, ?string $minor = null, ?string $family = null): array
    {
        $family ??= self::Family();
        if ($minor !== null && !preg_match('~^\d+\.\d+$~', $minor))
            $minor = null;
        $exts = [];
        foreach ($extensions as $e)
            if (is_string($e) && preg_match('~^[a-z0-9_]{1,40}$~', $e = strtolower($e)) && !in_array($e, self::BUILT_IN, true))
                $exts[] = $e;
        $pkgs = [];
        $ini = [];
        switch ($family)
        {
            case 'debian':
                $prefix = $minor !== null ? "php$minor" : 'php';
                $pkgs[] = "$prefix-cli";
                foreach ($exts as $e)
                    if (($p = array_key_exists($e, self::DEBIAN) ? self::DEBIAN[$e] : $e) !== null)
                        $pkgs[] = "$prefix-$p";
                $cmd = 'sudo apt install';
                break;
            case 'fedora':
                $pkgs[] = 'php-cli';
                foreach ($exts as $e)
                    if (($p = array_key_exists($e, self::FEDORA) ? self::FEDORA[$e] : "php-$e") !== null)
                        $pkgs[] = $p;
                $cmd = 'sudo dnf install';
                break;
            case 'arch':
                $pkgs[] = 'php';
                foreach ($exts as $e)
                {
                    if (isset(self::ARCH[$e]))
                        $pkgs[] = self::ARCH[$e];
                    $ini[] = $e;
                }
                $cmd = 'sudo pacman -S --needed';
                break;
            case 'suse':
                $pkgs[] = 'php8-cli';
                foreach ($exts as $e)
                    $pkgs[] = 'php8-' . match ($e) { 'pdo_pgsql' => 'pgsql', 'pdo_sqlite', 'sqlite3' => 'sqlite', 'pdo_mysql', 'mysqli' => 'mysql', 'dom', 'simplexml', 'xmlreader', 'xmlwriter' => 'xmlreader', default => $e };
                $cmd = 'sudo zypper install';
                break;
            default:
                return ['family' => null, 'command' => null, 'ini' => []];
        }
        return ['family' => $family, 'command' => $cmd . ' ' . implode(' ', array_values(array_unique($pkgs))), 'ini' => $ini];
    }
}
