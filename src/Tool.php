<?php

namespace XeControl;

use Phpxe\Desktop\Places;

/**
 * The phpxe-desktop command on this computer, and everything xe-control asks of it. xe-control never edits
 * phpxe-desktop's files itself: settings, runtimes and updates all go through the command (`settings set`, `runtime
 * default`, `update`, …), which checks what it's given again.
 */
final class Tool
{
    /** Settings that take auto | on | off, and the one that takes a backend. Keep in step with settings.rs. */
    public const CHOICES = ['dmabuf', 'compositing', 'hardwareVideo'];
    public const BACKENDS = ['auto', 'x11', 'wayland'];
    /** The variables settings.json may set (settings.rs ENV_PREFIXES; the command refuses others too). */
    public const ENV_PREFIXES = ['WEBKIT_', 'GST_', 'GDK_', 'GTK_', 'GSK_', 'LIBGL_', 'MESA_', '__GL_', '__NV_', '__EGL_', 'LIBVA_', 'VDPAU_'];

    /** Tests (and XECONTROL_TOOL) name the program. */
    public static ?string $path = null;

    /**
     * The phpxe-desktop command: the one installed for you (~/.local/bin; Windows: %LOCALAPPDATA%\phpxe-desktop\bin),
     * then everyone's (/usr/local/bin; Program Files), then the PATH; or null.
     */
    public static function Find(): ?string
    {
        if (self::$path !== null)
            return self::$path;
        if (($env = getenv('XECONTROL_TOOL')) && is_file($env) && (Places::IsWindows() || is_executable($env)))
            return $env;
        foreach ([Places::BinDir(), Places::BinDir(true)] as $dir)
        {
            $f = $dir . Places::Sep() . Places::Exe('phpxe-desktop');
            if (is_file($f) && (Places::IsWindows() || is_executable($f)))
                return $f;
        }
        return Places::Which('phpxe-desktop');
    }

    private static function Need(): string
    {
        return self::Find() ?? throw new \RuntimeException('phpxe-desktop isn\'t installed here (its installer: github.com/acidtumbleweed/phpxe-desktop).');
    }

    /** Runs phpxe-desktop with $args; throws with what it printed when it fails. */
    private static function Run(array $args, int $timeout = 60): string
    {
        $r = Proc::Run([self::Need(), ...$args], $timeout);
        if ($r['code'] !== 0)
            throw new \RuntimeException(self::Clean($r['out']) ?: 'phpxe-desktop ended with ' . $r['code'] . '.');
        return $r['out'];
    }

    /** "Error: …" lines as people read them. */
    private static function Clean(string $out): string
    {
        return trim(preg_replace('~^Error:\s*~m', '', $out));
    }

    /**
     * Everything in one answer (`info --json`): version, settings, runtimes. An older phpxe-desktop without `info`
     * answers with just its version and `old` = true (the page offers the update).
     */
    public static function Info(): array
    {
        $file = self::Find();
        if ($file === null)
            return ['installed' => false];
        // All of it: with a dozen apps installed the answer passes Proc::KEEP, and cut short it read as an old phpxe-desktop.
        $r = Proc::Run([$file, 'info', '--json'], 60, Proc::KEEP_DATA);
        // Its output includes stderr: the JSON is from the first line that opens it to the last that closes it.
        $json = preg_match('~^\{.*^\}~ms', $r['out'], $m) ? $m[0] : $r['out'];
        $data = $r['code'] === 0 ? json_decode($json, true) : null;
        if (is_array($data) && isset($data['version']))
            return ['installed' => true, 'old' => false, 'command' => $file] + $data;
        $v = Proc::Run([$file, 'version'], 20);
        $version = preg_match('~(\d+\.\d+\.\d+\S*)~', $v['out'], $m) ? $m[1] : '';
        return ['installed' => true, 'old' => true, 'command' => $file, 'version' => $version];
    }

    public static function Set(string $key, string $value): string
    {
        if (in_array($key, self::CHOICES, true))
        {
            if (!in_array($value, ['auto', 'on', 'off'], true))
                throw new \InvalidArgumentException("$key is auto, on or off.");
        }
        elseif ($key === 'backend')
        {
            if (!in_array($value, self::BACKENDS, true))
                throw new \InvalidArgumentException('The backend is auto, x11 or wayland.');
        }
        else
            throw new \InvalidArgumentException("There's no setting \"$key\".");
        return self::Run(['settings', 'set', $key, $value]);
    }

    public static function EnvNameOk(string $name): bool
    {
        if (!preg_match('~^[A-Z0-9_]+$~', $name))
            return false;
        foreach (self::ENV_PREFIXES as $p)
            if (str_starts_with($name, $p) && strlen($name) > strlen($p))
                return true;
        return false;
    }

    /** One of your own variables for app windows; $value null = take it away. */
    public static function Env(string $name, ?string $value): string
    {
        if (!self::EnvNameOk($name))
            throw new \InvalidArgumentException('Only variables starting ' . implode(' ', self::ENV_PREFIXES) . ' (capitals, digits and _).');
        if ($value !== null && (strlen($value) > 1000 || str_contains($value, "\0")))
            throw new \InvalidArgumentException('That value is too long.');
        return self::Run($value === null ? ['settings', 'env', $name] : ['settings', 'env', $name, $value]);
    }

    public static function Reset(): string
    {
        return self::Run(['settings', 'reset']);
    }

    private static function RuntimeName(string $name): string
    {
        if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$~', $name))
            throw new \InvalidArgumentException('That isn\'t a runtime\'s name.');
        return $name;
    }

    /** `php -i` of a runtime, run as apps run it. */
    public static function PhpInfo(string $name): string
    {
        return self::Run(['runtime', 'info', self::RuntimeName($name)], 60);
    }

    public static function MakeDefault(string $name): string
    {
        return self::Run(['runtime', 'default', self::RuntimeName($name)]);
    }

    /** Looks for the PHPs installed here and adds them to the list. */
    public static function Detect(): string
    {
        return self::Run(['runtime', 'detect'], 120);
    }

    /** The PHP versions the Static PHP workflow builds (`runtime fetch <minor>`), newest first. */
    public const FETCHABLE = ['8.4', '8.3'];

    /** Downloads a static PHP to bundle into apps (`runtime fetch`: checked against its .sha256 by the command). */
    public static function Fetch(string $minor): string
    {
        if (!in_array($minor, self::FETCHABLE, true))
            throw new \InvalidArgumentException('PHP ' . implode(' or ', self::FETCHABLE) . ' can be downloaded.');
        return self::Run(['runtime', 'fetch', $minor], 900);
    }

    /**
     * Installed apps and what each needs (`info --json` `apps`), with what can be done about it: `fix` per
     * requirement = 'update' (the newest phpxe-desktop, $newest, fits), 'market' (another app: xe-market gets it) or
     * null (nothing here can: e.g. a phpxe-desktop newer than any release); a system app's PHP that doesn't fit gets the
     * distribution's packages (`Packages::For`). null = this phpxe-desktop doesn't report apps (older than 0.5.7).
     */
    public static function Apps(array $info, ?string $newest, ?string $family = null): ?array
    {
        if (!is_array($info['apps'] ?? null))
            return null;
        $out = [];
        foreach ($info['apps'] as $a)
        {
            if (!is_array($a) || !is_string($a['id'] ?? null))
                continue;
            $needs = [];
            foreach (is_array($a['needs'] ?? null) ? $a['needs'] : [] as $n)
            {
                if (!is_array($n) || !is_string($n['name'] ?? null) || !is_string($n['range'] ?? null))
                    continue;
                $command = $n['name'] === 'phpxe-desktop';
                $fix = null;
                if (empty($n['ok']))
                    $fix = !$command ? 'market' : ($newest !== null && Range::Allows($newest, $n['range']) ? 'update' : null);
                $needs[] = ['name' => $n['name'], 'range' => $n['range'], 'have' => is_string($n['have'] ?? null) ? $n['have'] : null,
                    'ok' => !empty($n['ok']), 'command' => $command, 'fix' => $fix];
            }
            $php = is_array($a['php'] ?? null) ? $a['php'] : ['mode' => 'unknown'];
            if (($php['mode'] ?? '') === 'system' && empty($php['using']))
            {
                $missing = array_values(array_filter((array)($php['missing'] ?? []), 'is_string'));
                $php['packages'] = Packages::For(empty($php['versionFound']) ? (array)($php['extensions'] ?? []) : $missing, null, $family);
            }
            $fileFound = array_key_exists('fileFound', $a) ? !empty($a['fileFound']) : null;
            $checks = self::Checks($needs, $php, $fileFound);
            $ok = !in_array(false, array_column($checks, 'ok'), true);
            $out[] = ['id' => $a['id'], 'name' => (string)($a['name'] ?? '') ?: $a['id'], 'version' => (string)($a['version'] ?? ''),
                'kind' => (string)($a['kind'] ?? 'window'), 'system' => !empty($a['system']), 'file' => (string)($a['file'] ?? ''),
                'builtin' => in_array($a['id'], Uninstall::BUILTIN, true), 'needs' => $needs, 'php' => $php, 'ok' => $ok, 'checks' => $checks,
                'icon' => is_string($a['icon'] ?? null) && self::IconOk($a['id'], $a['icon']), 'running' => !empty($a['running']), 'fileFound' => $fileFound];
        }
        // Which installed apps need each one (they'd stop working without it).
        foreach ($out as &$app)
            $app['neededBy'] = array_values(array_map(fn($o) => $o['name'], array_filter($out,
                fn($o) => $o['id'] !== $app['id'] && in_array($app['id'], array_column(array_filter($o['needs'], fn($n) => !$n['command']), 'name'), true))));
        unset($app);
        usort($out, fn($x, $y) => [$x['ok'], strtolower($x['name'])] <=> [$y['ok'], strtolower($y['name'])]);
        return $out;
    }

    /**
     * The status marks on an app's row: each a check that's ok or not, with what it means for hovering (`detail`).
     * `file` only when the command says (0.5.23+).
     */
    public static function Checks(array $needs, array $php, ?bool $fileFound): array
    {
        $checks = [];
        if ($fileFound !== null)
            $checks[] = ['key' => 'file', 'label' => 'Its file', 'ok' => $fileFound,
                'detail' => $fileFound ? 'Its file is in place.' : 'Its file is missing: install it again in xe-market.'];
        $lines = array_map(function ($n) {
            $what = ($n['command'] ? 'phpxe-desktop' : $n['name']) . ' ' . $n['range'];
            return $n['ok'] ? "✓ $what ({$n['have']})" : "✗ $what: " . ($n['have'] !== null ? "{$n['have']} is installed" : 'not installed');
        }, $needs);
        $needsOk = !in_array(false, array_column($needs, 'ok'), true);
        $checks[] = ['key' => 'needs', 'label' => 'What it needs', 'ok' => $needsOk,
            'detail' => ($needsOk ? ($needs ? 'Has what it needs:' : 'Needs nothing besides itself.') : 'Missing something:') . ($lines ? "\n" . implode("\n", $lines) : '')];
        $mode = $php['mode'] ?? 'unknown';
        $phpOk = $mode !== 'system' || !empty($php['using']);
        $detail = match (true) {
            $mode === 'bundled' => 'Brings its own PHP.',
            $mode === 'fetched' => !empty($php['using']) ? 'Uses a shared PHP ' . ($php['using']['version'] ?? '') . '.' : 'Downloads its PHP the first time it starts.',
            $mode === 'system' && $phpOk => 'Uses this computer\'s PHP ' . ($php['using']['version'] ?? '') . '.',
            $mode === 'system' => 'No PHP here fits: ' . (empty($php['versionFound']) ? 'none has version ' . ($php['version'] ?? '') . '.' : 'missing ' . implode(', ', (array)($php['missing'] ?? [])) . '.'),
            default => 'Its PHP can\'t be read from its file.',
        };
        $checks[] = ['key' => 'php', 'label' => 'PHP', 'ok' => $phpOk, 'detail' => $detail];
        return $checks;
    }

    /** An installed app's icon as phpxe-desktop installed it: <...>/icons/hicolor/<size>/apps/<id>.png|svg, nothing else. */
    public static function IconOk(string $id, string $path): bool
    {
        return (bool)preg_match('~/icons/hicolor/[0-9a-z]+(x[0-9]+)?/apps/' . preg_quote($id, '~') . '\.(png|svg)$~', $path)
            && !str_contains($path, '/../') && is_file($path);
    }

    /** The icon file of an installed app (from `info --json`, never a path from the page), or null. */
    public static function Icon(array $info, string $id): ?string
    {
        foreach (is_array($info['apps'] ?? null) ? $info['apps'] : [] as $a)
            if (is_array($a) && ($a['id'] ?? null) === $id && is_string($a['icon'] ?? null) && self::IconOk($id, $a['icon']))
                return $a['icon'];
        return null;
    }

    /** A cache part's key as phpxe-desktop names them (cache.rs). */
    private const PART = '~^(copy|web|logs|site|other|app:[A-Za-z0-9._/-]{1,200})$~';

    private static function AppId(string $id): string
    {
        if (!preg_match('~^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)+$~', $id))
            throw new \InvalidArgumentException("\"$id\" isn't an app id.");
        return $id;
    }

    /** What an app keeps in its cache folder, part by part (`cache <id> --json`): running, bytes, parts. */
    public static function Cache(string $id): array
    {
        return self::CacheRun([self::AppId($id), '--json']);
    }

    /** Clears the parts named (`cache <id> --clear a,b`; the command refuses while the app runs). */
    public static function ClearCache(string $id, array $keys): array
    {
        $keys = array_values(array_unique(array_filter($keys, 'is_string')));
        if (!$keys)
            throw new \InvalidArgumentException('Pick something to clear.');
        foreach ($keys as $k)
            if (!preg_match(self::PART, $k))
                throw new \InvalidArgumentException("\"$k\" isn't a part of an app's cache.");
        return self::CacheRun([self::AppId($id), '--json', '--clear', implode(',', $keys)]);
    }

    /**
     * Ends a running app (`stop <id> --json`: each of its processes is asked to quit through its control socket, then
     * ended; $force kills one that won't stop). Never this app itself: closing its window is the way. Returns the pids
     * found/asked/terminated/killed/left and whether it's still running.
     */
    public static function Stop(string $id, bool $force = false): array
    {
        $id = self::AppId($id);
        if ($id === (string)getenv('PHPXE_APP_ID'))
            throw new \InvalidArgumentException('That\'s xe-control itself: close this window instead.');
        $r = Proc::Run([self::Need(), 'stop', $id, '--json', ...($force ? ['--force'] : [])], 60);
        $data = preg_match('~^\{.*\}\s*$~m', $r['out'], $m) ? json_decode($m[0], true) : null;
        if ($r['code'] !== 0 || !is_array($data))
        {
            if (str_contains($r['out'], 'no command "stop"'))
                throw new \RuntimeException('Update phpxe-desktop (Overview) to stop apps from here: its newest release can.');
            throw new \RuntimeException(self::Clean($r['out']) ?: 'phpxe-desktop ended with ' . $r['code'] . '.');
        }
        $pids = fn(string $k) => array_values(array_filter(is_array($data[$k] ?? null) ? $data[$k] : [], 'is_int'));
        return ['running' => !empty($data['running']), 'found' => $pids('found'), 'asked' => $pids('asked'), 'terminated' => $pids('terminated'), 'killed' => $pids('killed'), 'left' => $pids('left')];
    }

    private static function CacheRun(array $args): array
    {
        $r = Proc::Run([self::Need(), 'cache', ...$args], 300, Proc::KEEP_DATA);
        $data = preg_match('~^\{.*\}\s*$~m', $r['out'], $m) ? json_decode($m[0], true) : null;
        if ($r['code'] !== 0 || !is_array($data))
        {
            if (str_contains($r['out'], 'no command "cache"'))
                throw new \RuntimeException('Update phpxe-desktop (Overview) to clean up here: 0.5.23 and later can.');
            throw new \RuntimeException(self::Clean($r['out']) ?: 'phpxe-desktop ended with ' . $r['code'] . '.');
        }
        $parts = [];
        foreach (is_array($data['parts'] ?? null) ? $data['parts'] : [] as $p)
            if (is_array($p) && is_string($p['key'] ?? null) && preg_match(self::PART, $p['key']))
                $parts[] = ['key' => $p['key'], 'label' => (string)($p['label'] ?? $p['key']), 'about' => (string)($p['about'] ?? ''),
                    'bytes' => (int)($p['bytes'] ?? 0), 'keep' => !empty($p['keep'])];
        return ['running' => !empty($data['running']), 'bytes' => (int)($data['bytes'] ?? 0), 'freed' => isset($data['freed']) ? (int)$data['freed'] : null, 'parts' => $parts];
    }

    /**
     * Every version of the phpxe-desktop command on this computer (`info --json` `commands`): the shared one and those
     * kept beside it for apps that need another, each with the apps it serves (the shared one when it fits, else the
     * newest kept one that does: phpxe-desktop's requires::command_for). [] = this command doesn't report them.
     */
    public static function Commands(array $info, ?array $apps): array
    {
        $c = is_array($info['commands'] ?? null) ? $info['commands'] : null;
        if ($c === null)
            return [];
        $shared = is_string($c['shared'] ?? null) ? $c['shared'] : null;
        $kept = [];
        foreach (is_array($c['stored'] ?? null) ? $c['stored'] : [] as $k)
            if (is_array($k) && is_string($k['version'] ?? null) && preg_match('~^\d+\.\d+\.\d+[0-9A-Za-z.\-+]*$~', $k['version']))
                $kept[$k['version']] = ['version' => $k['version'], 'file' => (string)($k['file'] ?? ''), 'kept' => true, 'apps' => []];
        uksort($kept, fn($a, $b) => Range::Compare($b, $a));
        $out = $shared !== null ? [$shared . '#shared' => ['version' => $shared, 'file' => (string)($info['file'] ?? ''), 'kept' => false, 'apps' => []]] : [];
        $out += $kept;
        foreach ($apps ?? [] as $a)
            foreach ($a['needs'] as $n)
            {
                if (!$n['command'])
                    continue;
                $by = $shared !== null && Range::Allows($shared, $n['range']) ? "$shared#shared" : null;
                foreach ($by === null ? array_keys($kept) : [] as $v)
                    if (Range::Allows($v, $n['range']))
                    {
                        $by = $v;
                        break;
                    }
                if ($by !== null)
                    $out[$by]['apps'][] = $a['name'];
            }
        return array_values($out);
    }

    /** Removes a kept version (`update --forget`). */
    public static function Forget(string $version): string
    {
        if (!preg_match('~^\d+\.\d+\.\d+[0-9A-Za-z.\-+]*$~', $version))
            throw new \InvalidArgumentException("\"$version\" isn't a version.");
        return self::Run(['update', '--forget', $version], 60);
    }

    /** The check-up (`doctor`): its lines, each ok or not. */
    public static function Doctor(): array
    {
        $r = Proc::Run([self::Need(), 'doctor', sys_get_temp_dir()], 60);
        $lines = [];
        foreach (preg_split('~\R~', trim($r['out'])) as $line)
        {
            if ($line === '')
                continue;
            $state = str_starts_with($line, 'ok ') ? 'ok' : (str_starts_with($line, '!! ') ? 'bad' : 'note');
            $lines[] = ['state' => $state, 'text' => trim($state === 'note' ? $line : substr($line, 3))];
        }
        return $lines;
    }

    /**
     * Replaces the phpxe-desktop command with its newest release (`update`: downloaded from GitHub and checked against
     * its .sha256). One installed for everyone needs sudo: then it says so instead.
     */
    public static function Update(?string $version = null): array
    {
        $file = self::Need();
        if (!str_starts_with($file, Places::Home() . Places::Sep()) && !is_writable(dirname($file)))
            throw new \RuntimeException("phpxe-desktop is installed for everyone ($file): update it " . (Places::IsWindows()
                ? 'in a PowerShell window run as administrator with phpxe-desktop update.' : 'in a terminal with sudo phpxe-desktop update.'));
        $args = ['update'];
        if ($version !== null)
        {
            if (!preg_match('~^v?\d+\.\d+\.\d+([.-][0-9A-Za-z.-]+)?$~', $version))
                throw new \InvalidArgumentException('That isn\'t a version.');
            array_push($args, '--version', $version);
        }
        $r = Proc::Run([$file, ...$args], 600);
        if ($r['code'] !== 0)
            throw new \RuntimeException(self::Clean($r['out']) ?: 'The update didn\'t work.');
        return ['out' => trim($r['out'])];
    }
}
