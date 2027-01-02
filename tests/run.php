<?php

/*
 * xe-control's tests: php tests/run.php. No network: Http::$transport answers from memory. HOME points at a temporary
 * folder. A stub phpxe-desktop (a small shell script) checks what's asked of the command; with a real phpxe-desktop
 * (env PHPXE_DESKTOP, else on PATH) it also changes settings through it, in a settings file of its own
 * (PHPXE_SETTINGS), and runs the page's routes on php -S.
 */

use XeControl\Http;
use XeControl\Packages;
use XeControl\Range;
use XeControl\Releases;
use XeControl\Storage;
use XeControl\Uninstall;
use XeControl\Tool;
use XeControl\Proc;
use Phpxe\Desktop\Places;

require __DIR__ . '/../vendor/autoload.php';

$tmp = sys_get_temp_dir() . '/xe-control-tests-' . getmypid();
@mkdir("$tmp/home", 0777, true);
putenv("HOME=$tmp/home");
putenv("XDG_CONFIG_HOME=$tmp/home/.config");
putenv("PHPXE_SETTINGS=$tmp/settings.json");
// On Windows the library reads the profile folders, not HOME/XDG_*: those under $tmp too, and never this computer's.
if (Places::IsWindows())
    foreach (['USERPROFILE' => "$tmp/home", 'APPDATA' => "$tmp/home/AppData/Roaming", 'LOCALAPPDATA' => "$tmp/home/AppData/Local", 'ProgramData' => "$tmp/ProgramData", 'ProgramFiles' => "$tmp/Program Files"] as $k => $v)
        putenv("$k=$v");
if (!str_starts_with(Places::ToolConfig(), $tmp) || !str_starts_with(Places::AppsDir(), $tmp))
{
    fwrite(STDERR, 'The tests would touch this computer\'s own phpxe-desktop folders (' . Places::ToolConfig() . "): stopping.\n");
    exit(2);
}
// Windows can't start a shell script as a program: the stand-in programs answer from PHP there (fake()). Set
// XECONTROL_TEST_EMULATE=1 to run that way on Linux too.
$emulate = Places::IsWindows() || getenv('XECONTROL_TEST_EMULATE') === '1';
$fakes = [];
if ($emulate)
    Proc::$runner = function (array $argv) use (&$fakes) {
        if (isset($fakes[$argv[0]]))
            return ($fakes[$argv[0]])(array_slice($argv, 1));
        $runner = Proc::$runner;
        Proc::$runner = null;
        try
        {
            return Proc::Run($argv);
        }
        finally
        {
            Proc::$runner = $runner;
        }
    };

$passed = 0;
$failed = 0;
$skipped = 0;
function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try
    {
        $fn();
        echo "✓ $name\n";
        $passed++;
    }
    catch (\Throwable $e)
    {
        echo "✗ $name\n    {$e->getMessage()} (" . basename($e->getFile()) . ":{$e->getLine()})\n";
        $failed++;
    }
}
function ok(bool $cond, string $what = 'expected true'): void
{
    if (!$cond)
        throw new \RuntimeException($what);
}
function same(mixed $want, mixed $got, string $what = ''): void
{
    if ($want !== $got)
        throw new \RuntimeException(($what ? "$what: " : '') . 'expected ' . var_export($want, true) . ', got ' . var_export($got, true));
}
function throws(callable $fn, string $contains): void
{
    try
    {
        $fn();
    }
    catch (\Throwable $e)
    {
        if (!str_contains($e->getMessage(), $contains))
            throw new \RuntimeException("threw \"{$e->getMessage()}\", wanted \"$contains\"");
        return;
    }
    throw new \RuntimeException("didn't throw (wanted \"$contains\")");
}

/** A test that needs a POSIX shell or Linux's layout: run on Linux, noted and left out on Windows. */
function linux_test(string $name, callable $fn): void
{
    global $skipped;
    if (Places::IsWindows())
    {
        $skipped++;
        echo "- $name (Linux only)\n";
        return;
    }
    test($name, $fn);
}

/** Removes a folder and everything in it. */
function rm_rf(string $path): void
{
    if (is_link($path) || is_file($path))
    {
        @unlink($path);
        return;
    }
    if (!is_dir($path))
        return;
    foreach (scandir($path) ?: [] as $n)
        if ($n !== '.' && $n !== '..')
            rm_rf("$path/$n");
    @rmdir($path);
}

/**
 * A stand-in program at $file: the shell script $script, or, where a script can't be started as a program (Windows,
 * or emulating it), an empty file whose runs Proc::$runner answers with $emulation(fn(array $args): ['code', 'out']).
 */
function fake(string $file, string $script, Closure $emulation): string
{
    global $emulate, $fakes;
    @mkdir(dirname($file), 0777, true);
    if ($emulate)
    {
        file_put_contents($file, '');
        $fakes[$file] = $emulation;
        return $file;
    }
    file_put_contents($file, $script);
    chmod($file, 0755);
    return $file;
}

/** Appends a run's arguments to $log, as the shell scripts' `printf '%s\n' "$*"` does. */
function logged(string $log, array $args): void
{
    file_put_contents($log, implode(' ', $args) . "\n", FILE_APPEND);
}

/** A stand-in phpxe-desktop: writes its arguments to $log, answers like an old version without `info`. */
function stub(string $dir, string $log, int $code = 0, string $say = ''): string
{
    $script = "#!/bin/sh\nprintf '%s\\n' \"\$*\" >> " . escapeshellarg($log) . "\n"
        . "case \"\$1\" in version) echo 'phpxe-desktop 0.4.9 (x86_64-linux-gnu)'; exit 0;; info) echo 'Error: unknown command'; exit 2;;\n"
        . "doctor) printf 'phpxe-desktop 0.4.9\\nok WebKitGTK 4.1\\n!! a display\\n   runtime config x\\n'; exit 0;; esac\n"
        . ($say !== '' ? 'echo ' . escapeshellarg($say) . "\n" : '') . "exit $code\n";
    return fake("$dir/" . Places::Exe('phpxe-desktop'), $script, function (array $args) use ($log, $code, $say) {
        logged($log, $args);
        return match ($args[0] ?? '') {
            'version' => ['code' => 0, 'out' => "phpxe-desktop 0.4.9 (x86_64-linux-gnu)\n"],
            'info' => ['code' => 2, 'out' => "Error: unknown command\n"],
            'doctor' => ['code' => 0, 'out' => "phpxe-desktop 0.4.9\nok WebKitGTK 4.1\n!! a display\n   runtime config x\n"],
            default => ['code' => $code, 'out' => $say === '' ? '' : "$say\n"],
        };
    });
}

/** A stand-in that logs its arguments and prints $out (the first line a warning, then JSON, as phpxe-desktop does). */
function stub_saying(string $file, string $log, string $json): string
{
    $script = "#!/bin/sh\nprintf '%s\\n' \"\$*\" >> " . escapeshellarg($log) . "\necho 'a warning on stderr'\necho " . escapeshellarg($json) . "\n";
    return fake($file, $script, function (array $args) use ($log, $json) {
        logged($log, $args);
        return ['code' => 0, 'out' => "a warning on stderr\n$json\n"];
    });
}

/** A stand-in older phpxe-desktop without the command $command. */
function stub_without(string $file, string $command): string
{
    return fake($file, "#!/bin/sh\necho 'Error: there'\"'\"'s no command \"$command\"'\nexit 1\n",
        fn(array $args) => ['code' => 1, 'out' => "Error: there's no command \"$command\"\n"]);
}

test('a long answer that is read as data is kept whole (info --json with many apps was cut and read as an old phpxe-desktop)', function () {
    $runner = Proc::$runner;
    Proc::$runner = null;
    try
    {
        $code = 'echo json_encode(["version" => "9.9.9", "apps" => array_fill(0, 400, str_repeat("x", 100))], JSON_PRETTY_PRINT);';
        $cut = Proc::Run([PHP_BINARY, '-r', $code], 30);
        ok(strlen($cut['out']) <= Proc::KEEP && json_decode($cut['out'], true) === null, 'the default keeps only the end');
        $whole = Proc::Run([PHP_BINARY, '-r', $code], 30, Proc::KEEP_DATA);
        same('9.9.9', json_decode($whole['out'], true)['version'] ?? null);
    }
    finally
    {
        Proc::$runner = $runner;
    }
});

test('Releases: GitHub\'s answer is read (tag, date, notes, only its own page); versions compare', function () use ($tmp) {
    $r = Releases::Read(['tag_name' => 'v0.5.2', 'published_at' => '2026-12-07T10:00:00Z', 'body' => " Fixes \n", 'html_url' => 'https://evil.example/x']);
    same('0.5.2', $r['version']);
    same('2026-12-07', $r['date']);
    same('Fixes', $r['notes']);
    same('https://github.com/acidtumbleweed/phpxe-desktop/releases', $r['url']);
    same(1, Releases::Compare('0.5.2', '0.5.1'));
    same(0, Releases::Compare('v0.5.2', '0.5.2'));
    same(-1, Releases::Compare('0.5.2-rc1', '0.5.2'));

    $asked = 0;
    Http::$transport = function () use (&$asked) { $asked++; return json_encode(['tag_name' => 'v0.6.0']); };
    $rel = new Releases("$tmp/cache1");
    @mkdir("$tmp/cache1");
    same('0.6.0', $rel->Latest()['version']);
    same('0.6.0', $rel->Latest()['version']);
    same(1, $asked, 'asked once, then remembered');
    $rel->Latest(true);
    same(2, $asked, 'fresh asks again');
    Http::$transport = fn() => null;
    $kept = $rel->Latest(true);
    same('0.6.0', $kept['version'], 'no answer keeps what was known');
    ok(!empty($kept['stale']));
    Http::$transport = fn() => null;
    $none = (new Releases("$tmp/nowhere"))->Latest();
    ok(isset($none['error']));
});

test('Variable names: only the prefixes app windows may set', function () {
    ok(Tool::EnvNameOk('WEBKIT_DISABLE_DMABUF_RENDERER'));
    ok(Tool::EnvNameOk('__NV_PRIME_RENDER_OFFLOAD'));
    ok(!Tool::EnvNameOk('WEBKIT_'), 'a prefix alone');
    ok(!Tool::EnvNameOk('LD_PRELOAD'));
    ok(!Tool::EnvNameOk('PATH'));
    ok(!Tool::EnvNameOk('webkit_x'));
    ok(!Tool::EnvNameOk('GST_X;rm'));
});

test('The command: arguments as asked, wrong values refused before it runs, an old version noticed', function () use ($tmp) {
    $log = "$tmp/stub.log";
    Tool::$path = stub("$tmp/stub", $log);
    $info = Tool::Info();
    ok($info['old'], 'no info = old');
    same('0.4.9', $info['version']);
    Tool::Set('dmabuf', 'off');
    Tool::Set('backend', 'x11');
    Tool::Env('GST_DEBUG', '2');
    Tool::Env('GST_DEBUG', null);
    Tool::Reset();
    Tool::MakeDefault('php8.3');
    $lines = file($log, FILE_IGNORE_NEW_LINES);
    same(['info --json', 'version', 'settings set dmabuf off', 'settings set backend x11', 'settings env GST_DEBUG 2', 'settings env GST_DEBUG', 'settings reset', 'runtime default php8.3'], $lines);
    throws(fn() => Tool::Set('dmabuf', 'maybe'), 'auto, on or off');
    throws(fn() => Tool::Set('backend', 'mir'), 'auto, x11 or wayland');
    throws(fn() => Tool::Set('LD_PRELOAD', 'x'), 'no setting');
    throws(fn() => Tool::Env('LD_PRELOAD', 'x'), 'Only variables');
    throws(fn() => Tool::MakeDefault('../x'), 'runtime');
    throws(fn() => Tool::Update('latest; rm'), 'version');
    same(8, count(file($log)), 'nothing refused reached the command');

    $doc = Tool::Doctor();
    same(['note', 'ok', 'bad', 'note'], array_column($doc, 'state'));
    same('WebKitGTK 4.1', $doc[1]['text']);

    Tool::$path = stub("$tmp/stub2", "$tmp/stub2.log", 3, 'Error: no such runtime');
    throws(fn() => Tool::MakeDefault('nope'), 'no such runtime');
    Tool::$path = "$tmp/none/" . Places::Exe('phpxe-desktop');
    Tool::$path = null;
    putenv('PATH=/nonexistent');
    same(['installed' => false], Tool::Info());
    throws(fn() => Tool::Reset(), 'isn\'t installed');
});

test('Packages: the distribution is read from os-release; each one names its own packages', function () use ($tmp) {
    file_put_contents("$tmp/os-release", "NAME=\"Linux Mint\"\nID=linuxmint\nID_LIKE=\"ubuntu debian\"\n");
    Packages::$osRelease = "$tmp/os-release";
    same('debian', Packages::Family());
    same('sudo apt install php-cli php-pgsql php-mbstring php-xml', Packages::For(['pdo_pgsql', 'pgsql', 'mbstring', 'dom', 'ctype', 'json'])['command'],
        'one package for several extensions; built-in ones need nothing');
    same('sudo apt install php8.3-cli php8.3-sqlite3', Packages::For(['pdo_sqlite'], '8.3')['command']);
    file_put_contents("$tmp/os-release", "ID=fedora\n");
    same('sudo dnf install php-cli php-pdo php-pecl-imagick', Packages::For(['pdo_sqlite', 'imagick'])['command']);
    $arch = Packages::For(['gd', 'bcmath'], null, 'arch');
    same('sudo pacman -S --needed php php-gd', $arch['command']);
    same(['gd', 'bcmath'], $arch['ini'], 'Arch: switched on in php.ini');
    same(null, Packages::For(['gd'], null, 'plan9')['command']);
    same('sudo apt install php-cli', Packages::For(['bad; rm -rf /', '../x'], '8.3; x', 'debian')['command'], 'nothing odd reaches the command');
    file_put_contents("$tmp/os-release", "ID=gentoo\n");
    same(null, Packages::Family());
});

test('Command versions: the shared one and kept ones, each with the apps it serves', function () {
    $info = ['file' => '/home/x/.local/bin/phpxe-desktop', 'commands' => ['shared' => '0.6.0', 'stored' => [['version' => '0.4.9', 'file' => '/k/0.4.9/phpxe-desktop'], ['version' => '0.5.6', 'file' => '/k/0.5.6/phpxe-desktop'], ['version' => 'bad', 'file' => '']]]];
    $apps = [['name' => 'New', 'needs' => [['command' => true, 'range' => '>=0.5.7']]], ['name' => 'Old', 'needs' => [['command' => true, 'range' => '<0.6']]],
        ['name' => 'Agent', 'needs' => [['command' => false, 'range' => '^1']]]];
    $c = Tool::Commands($info, $apps);
    same(['0.6.0', '0.5.6', '0.4.9'], array_column($c, 'version'));
    same([['New'], ['Old'], []], array_column($c, 'apps'), 'the newest kept one that fits');
    same([false, true, true], array_column($c, 'kept'));
    same([], Tool::Commands(['version' => '0.5.0'], $apps), 'an older command says nothing');
    throws(fn() => Tool::Forget('1; rm'), 'isn\'t a version');
});

test('Apps: what each installed app needs, with what can be done about it; an older command says nothing', function () {
    same(null, Tool::Apps(['version' => '0.5.6'], '0.5.7'), 'no apps key = an older phpxe-desktop');
    $info = ['apps' => [
        ['id' => 'com.example.fine', 'name' => 'Fine', 'version' => '1.0.0', 'needs' => [['name' => 'phpxe-desktop', 'range' => '>=0.5', 'have' => '0.5.7', 'ok' => true]], 'php' => ['mode' => 'bundled']],
        ['id' => 'com.example.writer', 'name' => 'Writer', 'version' => '2.1.0', 'needs' => [
            ['name' => 'phpxe-desktop', 'range' => '>=0.5.7', 'have' => '0.5.6', 'ok' => false],
            ['name' => 'com.example.agent', 'range' => '^0.2', 'have' => null, 'ok' => false],
            ['name' => 'phpxe-desktop', 'range' => '>=9', 'have' => '0.5.6', 'ok' => false]],
            'php' => ['mode' => 'system', 'version' => '>=8.2', 'extensions' => ['mbstring', 'pdo_pgsql'], 'using' => null, 'versionFound' => true, 'missing' => ['pdo_pgsql']]],
        'junk', ['name' => 'no id'],
    ]];
    $apps = Tool::Apps($info, '0.5.7', 'debian');
    same(['Writer', 'Fine'], array_column($apps, 'name'), 'the ones that need something first');
    same([false, true], array_column($apps, 'ok'));
    same(['update', 'market', null], array_column($apps[0]['needs'], 'fix'), 'update when the newest fits; another app = xe-market; nothing newer = nothing to press');
    same('sudo apt install php-cli php-pgsql', $apps[0]['php']['packages']['command'], 'only what the nearest PHP lacks');
    $info['apps'][1]['php']['versionFound'] = false;
    same('sudo apt install php-cli php-mbstring php-pgsql', Tool::Apps($info, null, 'debian')[0]['php']['packages']['command'], 'no PHP of that version: all of them');
    same([null, 'market', null], array_column(Tool::Apps($info, null, 'debian')[0]['needs'], 'fix'), 'no release known: no update button');
    ok(Range::Allows('0.5.7', '>=0.5.7') && !Range::Allows('0.5.6', '^0.5.7'), 'ranges as phpxe-desktop reads them');
});

test('Installed apps: room each takes, who needs whom, and Uninstall through the app itself', function () use ($tmp) {
    $home = "$tmp/un";
    @mkdir("$home/bin", 0777, true);
    // A stand-in app file: logs its arguments, and on --uninstall removes itself like phpxe-desktop's would.
    $app = "$home/bin/" . Places::Exe('writer');
    fake($app, "#!/bin/sh\nprintf '%s\\n' \"\$*\" >> " . escapeshellarg("$home/log") . "\n/bin/rm -rf " . escapeshellarg("$home/cache/com.example.writer/versions") . "\n"
        . "[ \"\$2\" = --purge ] && /bin/rm -rf " . escapeshellarg("$home/data/com.example.writer") . "\n/bin/rm -f \"\$0\"\necho 'Writer is uninstalled.'\n",
        function (array $args) use ($home, $app) {
            logged("$home/log", $args);
            rm_rf("$home/cache/com.example.writer/versions");
            if (($args[1] ?? '') === '--purge')
                rm_rf("$home/data/com.example.writer");
            @unlink($app);
            return ['code' => 0, 'out' => "Writer is uninstalled.\n"];
        });
    foreach (["cache/com.example.writer/versions/abc/app" => 3000, "cache/com.example.writer/webview" => 500, "data/com.example.writer" => 2000] as $dir => $bytes)
    {
        @mkdir("$home/$dir", 0777, true);
        file_put_contents("$home/$dir/f", str_repeat('x', $bytes));
    }
    Storage::$cacheRoot = "$home/cache";
    Storage::$dataRoot = "$home/data";
    $info = ['apps' => [
        ['id' => 'com.example.writer', 'name' => 'Writer', 'version' => '1.0.0', 'file' => $app, 'needs' => [], 'php' => ['mode' => 'bundled']],
        ['id' => 'com.example.notes', 'name' => 'Notes', 'version' => '1.0.0', 'file' => "$home/bin/notes", 'needs' => [['name' => 'com.example.writer', 'range' => '^1', 'have' => '1.0.0', 'ok' => true]], 'php' => ['mode' => 'bundled']],
        ['id' => 'com.acidtumbleweed.xemarket', 'name' => 'xe-market', 'version' => '0.2.18', 'file' => "$home/bin/xe-market", 'needs' => [], 'php' => ['mode' => 'bundled']],
        ['id' => 'com.example.shared', 'name' => 'Shared', 'version' => '1.0.0', 'system' => true, 'kind' => 'console', 'file' => '/opt/phpxe-desktop/shared', 'needs' => [], 'php' => ['mode' => 'bundled']],
    ]];
    $apps = array_column(Tool::Apps($info, null), null, 'id');
    same(['Notes'], $apps['com.example.writer']['neededBy'], 'who needs it');
    same([], $apps['com.example.notes']['neededBy']);
    ok($apps['com.acidtumbleweed.xemarket']['builtin'] && !$apps['com.example.writer']['builtin'], 'apps that come with phpxe-desktop are marked');
    $size = Storage::Of($apps['com.example.writer']);
    same([filesize($app), 3000, 500, 2000], [$size['file'], $size['unpacked'], $size['cache'], $size['data']], 'its file, the copy it runs from, cache, saved data');

    $list = array_values($apps);
    throws(fn() => Uninstall::Run($list, 'com.example.nope', false, false), 'isn\'t installed');
    throws(fn() => Uninstall::Run($list, 'com.acidtumbleweed.xemarket', false, true), 'comes with phpxe-desktop');
    throws(fn() => Uninstall::Run($list, 'com.example.shared', true, false), 'sudo /opt/phpxe-desktop/shared --phpxe-uninstall --phpxe-purge');
    throws(fn() => Uninstall::Run($list, 'com.example.writer', false, false), 'Notes needs Writer');
    throws(fn() => Uninstall::Run($list, 'com.example.notes', false, false), 'file is gone');
    ok(!is_file("$home/log"), 'nothing ran for any of those');
    same('Writer is uninstalled.', Uninstall::Run($list, 'com.example.writer', false, true), 'anyway = the person said yes');
    same("--uninstall\n", file_get_contents("$home/log"), 'the app uninstalls itself, no --purge');
    clearstatcache();
    $after = Storage::Of($apps['com.example.writer']);
    same([0, 0, 2000], [$after['file'], $after['unpacked'], $after['data']], 'what it saved stays');
    Storage::$cacheRoot = Storage::$dataRoot = null;
});

test('Apps list: status marks with what\'s missing, icons only where phpxe-desktop installs them', function () use ($tmp) {
    $icons = "$tmp/share/icons/hicolor/256x256/apps";
    @mkdir($icons, 0777, true);
    file_put_contents("$icons/com.example.notes.png", 'png');
    file_put_contents("$tmp/share/evil.png", 'x');
    $info = ['apps' => [
        ['id' => 'com.example.notes', 'name' => 'Notes', 'version' => '1.0.0', 'file' => '/x', 'icon' => "$icons/com.example.notes.png", 'running' => true, 'fileFound' => true,
            'needs' => [['name' => 'phpxe-desktop', 'range' => '^0.6', 'have' => '0.5.22', 'ok' => false]], 'php' => ['mode' => 'bundled']],
        ['id' => 'com.example.gone', 'name' => 'Gone', 'version' => '1.0.0', 'file' => '/y', 'icon' => "$tmp/share/evil.png", 'fileFound' => false, 'needs' => [], 'php' => ['mode' => 'unknown']],
        ['id' => 'com.example.old', 'name' => 'Old', 'version' => '1.0.0', 'file' => '/z', 'needs' => [], 'php' => ['mode' => 'system', 'using' => ['version' => '8.3.1']]],
    ]];
    $apps = array_column(Tool::Apps($info, null), null, 'id');
    $notes = $apps['com.example.notes'];
    same(['file', 'needs', 'php'], array_column($notes['checks'], 'key'));
    same([true, false, true], array_column($notes['checks'], 'ok'));
    ok(str_contains($notes['checks'][1]['detail'], '✗ phpxe-desktop ^0.6: 0.5.22 is installed'), 'the hover names what\'s missing');
    ok($notes['icon'] && $notes['running'] && !$notes['ok']);
    $gone = $apps['com.example.gone'];
    ok(!$gone['icon'], 'an icon anywhere else isn\'t served');
    same(false, $gone['checks'][0]['ok']);
    ok(str_contains($gone['checks'][0]['detail'], 'xe-market'), 'a missing file points at xe-market');
    ok(!$gone['ok'], 'a missing file = needs something');
    same(['needs', 'php'], array_column($apps['com.example.old']['checks'], 'key'), 'an older command: no file check');
    ok($apps['com.example.old']['ok']);
    same("$icons/com.example.notes.png", Tool::Icon($info, 'com.example.notes'));
    same(null, Tool::Icon($info, 'com.example.gone'));
    same(null, Tool::Icon($info, 'com.example.nope'));
});

test('Clean up: the parts phpxe-desktop names, cleared through it; nothing odd reaches it', function () use ($tmp) {
    $log = "$tmp/cache.log";
    @mkdir("$tmp/cstub", 0777, true);
    $file = "$tmp/cstub/" . Places::Exe('phpxe-desktop');
    $json = json_encode(['id' => 'com.example.notes', 'running' => false, 'bytes' => 30, 'freed' => null, 'parts' => [
        ['key' => 'copy', 'label' => 'Unpacked app', 'about' => 'x', 'bytes' => 10, 'keep' => false],
        ['key' => 'app:thumbs', 'label' => 'Thumbnails', 'about' => 'y', 'bytes' => 15, 'keep' => false],
        ['key' => 'site', 'label' => 'Saved page data', 'about' => 'z', 'bytes' => 5, 'keep' => true],
        ['key' => '../etc', 'label' => 'bad', 'bytes' => 1],
    ]]);
    stub_saying($file, $log, $json);
    Tool::$path = $file;
    $c = Tool::Cache('com.example.notes');
    same(['copy', 'app:thumbs', 'site'], array_column($c['parts'], 'key'), 'only parts with a key phpxe-desktop could name');
    same([false, false, true], array_column($c['parts'], 'keep'));
    Tool::ClearCache('com.example.notes', ['copy', 'app:thumbs']);
    throws(fn() => Tool::ClearCache('com.example.notes', ['../x']), 'isn\'t a part');
    throws(fn() => Tool::ClearCache('com.example.notes', []), 'Pick something');
    throws(fn() => Tool::Cache('../etc'), 'isn\'t an app id');
    same(['cache com.example.notes --json', 'cache com.example.notes --json --clear copy,app:thumbs'], file($log, FILE_IGNORE_NEW_LINES));
    stub_without($file, 'cache');
    throws(fn() => Tool::Cache('com.example.notes'), 'Update phpxe-desktop');
    Tool::$path = null;
});

test('Stop: through phpxe-desktop stop (asked, then ended; --force), never xe-control itself', function () use ($tmp) {
    $log = "$tmp/stop.log";
    @mkdir("$tmp/sstub", 0777, true);
    $file = "$tmp/sstub/" . Places::Exe('phpxe-desktop');
    $json = json_encode(['id' => 'com.example.notes', 'found' => [4242, 'x'], 'asked' => [4242], 'terminated' => [], 'killed' => [], 'left' => [], 'running' => false]);
    stub_saying($file, $log, $json);
    Tool::$path = $file;
    $r = Tool::Stop('com.example.notes');
    same([false, [4242], [4242], []], [$r['running'], $r['found'], $r['asked'], $r['left']], 'what phpxe-desktop said, pids only');
    Tool::Stop('com.example.notes', true);
    same(['stop com.example.notes --json', 'stop com.example.notes --json --force'], file($log, FILE_IGNORE_NEW_LINES));
    throws(fn() => Tool::Stop('../etc'), 'isn\'t an app id');
    putenv('PHPXE_APP_ID=com.example.notes');
    try
    {
        throws(fn() => Tool::Stop('com.example.notes'), 'xe-control itself');
    }
    finally
    {
        putenv('PHPXE_APP_ID');
    }
    stub_without($file, 'stop');
    throws(fn() => Tool::Stop('com.example.notes'), 'Update phpxe-desktop');
    Tool::$path = null;
});

test('PHP downloads: only the versions the workflow builds reach the command', function () use ($tmp) {
    $log = "$tmp/fetch.log";
    Tool::$path = stub("$tmp/stub-fetch", $log);
    Tool::Fetch('8.4');
    throws(fn() => Tool::Fetch('8.4; rm'), 'can be downloaded');
    throws(fn() => Tool::Fetch('7.4'), 'can be downloaded');
    same(['runtime fetch 8.4'], file($log, FILE_IGNORE_NEW_LINES));
    Tool::$path = null;
});

linux_test('Updating: one installed for everyone (a folder you can\'t write) says to use sudo', function () use ($tmp) {
    if (posix_geteuid() === 0)
    {
        echo "  (skipped as root: every folder is writable)\n";
        return;
    }
    Tool::$path = '/usr/bin/env';
    throws(fn() => Tool::Update(), 'sudo');
});

// The real phpxe-desktop, on Linux (on Windows it keeps its settings and apps in the real profile, not the tests').
$real = Places::IsWindows() ? null : (getenv('PHPXE_DESKTOP') ?: null);
if ($real === null && !Places::IsWindows())
    foreach (explode(':', '/usr/local/bin:/usr/bin:' . getenv('HOME') . '/.local/bin') as $d)
        if (is_executable("$d/phpxe-desktop"))
            $real = "$d/phpxe-desktop";
if (!Places::IsWindows())
    putenv('PATH=/usr/local/bin:/usr/bin:/bin');

if ($real !== null && str_contains((string)shell_exec(escapeshellarg($real) . ' help 2>&1'), 'settings'))
{
    test('With phpxe-desktop: settings go through it into its file, and info shows what apps would get', function () use ($real, $tmp) {
        Tool::$path = $real;
        Tool::Set('dmabuf', 'off');
        Tool::Env('GST_DEBUG', '2');
        $saved = json_decode(file_get_contents("$tmp/settings.json"), true);
        same('off', $saved['dmabuf']);
        same('2', $saved['env']['GST_DEBUG']);
        $info = Tool::Info();
        ok(!$info['old']);
        $names = array_column($info['settings']['sets'], 'name');
        ok(in_array('WEBKIT_DISABLE_DMABUF_RENDERER', $names, true), 'the dmabuf option shows');
        ok(in_array('GST_DEBUG', $names, true));
        Tool::Reset();
        ok(!is_file("$tmp/settings.json") || (json_decode(file_get_contents("$tmp/settings.json"), true)['env'] ?? []) === []);
    });

    test('The page: state, POSTs need the header and a local host', function () use ($real, $tmp) {
        $port = 8190 + random_int(10, 400);
        $env = ['XECONTROL_TOOL' => $real, 'XECONTROL_CACHE' => "$tmp/cache2", 'PHPXE_SETTINGS' => "$tmp/settings.json", 'HOME' => "$tmp/home", 'PATH' => getenv('PATH')];
        $proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', dirname(__DIR__) . '/public'], [1 => ['file', Places::Null(), 'w'], 2 => ['file', Places::Null(), 'w']], $pipes, null, $env);
        try
        {
            $ask = function (string $method, string $path, ?string $body = null, array $headers = []) use ($port) {
                for ($i = 0; $i < 50; $i++)
                {
                    $ctx = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'content' => $body ?? '', 'header' => implode("\r\n", $headers)]]);
                    $out = @file_get_contents("http://127.0.0.1:$port$path", false, $ctx);
                    if ($out !== false)
                        return [(int)explode(' ', $http_response_header[0])[1], json_decode($out, true) ?? $out];
                    usleep(100_000);
                }
                throw new \RuntimeException('the server didn\'t start');
            };
            [$code, $page] = $ask('GET', '/');
            same(200, $code);
            ok(str_contains($page, 'control.js'));
            [, $state] = $ask('GET', '/api/state');
            same(true, $state['tool']['installed']);
            same(json_decode(file_get_contents(dirname(__DIR__) . '/phpxe-desktop.json'), true)['version'], $state['control'], 'its own version');
            [$code, $sizes] = $ask('GET', '/api/storage');
            same(200, $code);
            ok(is_array($sizes['apps'] ?? null), 'sizes for the installed apps (none here)');
            [$code, $r] = $ask('POST', '/api/uninstall', '{"id":"com.example.nope"}', ['X-Xe-Control: 1']);
            same([422, 'That app isn\'t installed.'], [$code, $r['error']], 'only an installed app, by id');
            [$code] = $ask('POST', '/api/uninstall', '{"id":"com.example.nope"}');
            same(403, $code, 'uninstall needs the header too');
            [$code] = $ask('POST', '/api/settings/reset');
            same(403, $code, 'no header');
            [$code] = $ask('POST', '/api/settings/reset', '{}', ['X-Xe-Control: 1', 'Host: evil.example']);
            same(403, $code, 'another host');
            [$code, $r] = $ask('POST', '/api/settings/set', '{"key":"compositing","value":"off"}', ['X-Xe-Control: 1', 'Content-Type: application/json']);
            same(200, $code);
            same('off', json_decode(file_get_contents("$tmp/settings.json"), true)['compositing']);
            [$code, $r] = $ask('POST', '/api/settings/set', '{"key":"compositing","value":"bad"}', ['X-Xe-Control: 1']);
            same(422, $code);
            ok(str_contains($r['error'], 'auto, on or off'));
        }
        finally
        {
            proc_terminate($proc);
            proc_close($proc);
        }
    });
}
else
    echo "(no phpxe-desktop with settings found: set PHPXE_DESKTOP to also test with a real one)\n";

// Tidy up (only this run's own folder).
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f)
    $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
rmdir($tmp);

echo "\n$passed passed, $failed failed" . ($skipped ? ", $skipped left out on Windows" : '') . "\n";
exit($failed ? 1 : 0);
