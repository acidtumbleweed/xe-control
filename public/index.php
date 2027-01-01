<?php

/*
 * xe-control's front controller: every request that isn't a file in public/ comes here.
 *
 *   GET  /                        the page (Overview, App windows, PHP, Check-up; drawn by js/control.js)
 *   POST /api/command/forget {version}   remove a kept version of the command
 *   GET  /api/storage             how much room each installed app takes (file, running copy, cache, data) + shared PHPs
 *   POST /api/uninstall {id, purge, anyway}   the app uninstalls itself (--uninstall [--purge]); says what it freed
 *   GET  /api/icon?id=            an installed app's icon (the hicolor file its install added)
 *   GET  /api/cache?id=           what an app keeps in its cache folder, part by part (`cache <id> --json`)
 *   POST /api/cache/clear {id, keys}   clears those parts (not while it runs); POST /api/repair {id} = its unpacked copy
 *   POST /api/stop {id, force}    ends a running app (`stop <id> --json [--force]`); never xe-control itself
 *   GET  /api/state[?fresh=1]     phpxe-desktop here (`info --json`) + its newest release + this app's version
 *                                 + installed apps and what they need (`apps`, with fixes) + what can be downloaded
 *   GET  /api/doctor              the check-up's lines
 *   GET  /api/phpinfo?name=       php -i of a runtime
 *   POST /api/settings/set {key, value} | /api/settings/env {name, value|null} | /api/settings/reset
 *   POST /api/runtime/default {name} | /api/runtime/detect | /api/runtime/fetch {version} (a static PHP to bundle)
 *   POST /api/update              phpxe-desktop's newest release replaces the command
 *   POST /api/open-market         opens xe-market (where xe-market and xe-control themselves are updated)
 *
 * POSTs need header X-Xe-Control: 1 and a local Host (another site can't send that without asking first).
 * It runs the same in phpxe-desktop and in a browser (php -S 127.0.0.1:8190 -t public).
 */

use Acidtumbleweed\Phpxe\Assembly\AssemblyLoader;
use Acidtumbleweed\Phpxe\Assembly\Pipeline\Import\PhpImporter;
use Phpxe\Desktop\Desktop;
use Phpxe\Desktop\Places;
use XeControl\Proc;
use XeControl\Releases;
use XeControl\Storage;
use XeControl\Uninstall;
use XeControl\Tool;

// php -S with this file as its router: files in public/ as they are.
if (PHP_SAPI === 'cli-server' && ($file = realpath(__DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH))) !== false
    && is_file($file) && str_starts_with($file, __DIR__ . '/') && !str_ends_with($file, '.php'))
    return false;

require __DIR__ . '/../vendor/autoload.php';

$desktop = Desktop::IsDesktop();
$cacheDir = $desktop ? Desktop::CacheDir() : (getenv('XECONTROL_CACHE') ?: __DIR__ . '/../storage/cache');
@mkdir($cacheDir, 0775, true);
$releases = new Releases($cacheDir);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function body(): array
{
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function str_in(array $b, string $k): string
{
    return is_string($b[$k] ?? null) ? trim($b[$k]) : '';
}

/** This app's own version (its manifest beside the code). */
function own_version(): string
{
    $dir = Desktop::IsDesktop() ? Desktop::AppDir() : dirname(__DIR__);
    $m = json_decode((string)@file_get_contents($dir . '/phpxe-desktop.json'), true);
    return is_array($m) ? (string)($m['version'] ?? '') : '';
}

/** xe-market's program, if it's installed (its installed.json, yours before everyone's; else its command). */
function market_file(): ?string
{
    $i = Places::Installed('com.acidtumbleweed.xemarket');
    if ($i !== null && is_file($i['file']))
        return $i['file'];
    foreach ([Places::BinDir(), Places::BinDir(true)] as $dir)
    {
        $f = $dir . Places::Sep() . Places::Exe('xe-market');
        if (is_file($f) && (Places::IsWindows() || is_executable($f)))
            return $f;
    }
    return null;
}

/** The installed apps as `info --json` says now (never a list the page sent). */
function installed_apps(): array
{
    return Tool::Apps(Tool::Info(), null) ?? throw new \RuntimeException('Update phpxe-desktop first: this version doesn\'t list installed apps.');
}

/** One installed app by id (never anything the page names but an id). */
function installed_app(string $id): array
{
    foreach (installed_apps() as $a)
        if ($a['id'] === $id)
            return $a;
    throw new \InvalidArgumentException('That app isn\'t installed.');
}

/** Repair: its unpacked copy goes, and the next start unpacks a fresh one from its file (what it saved stays). */
function repair(string $id): array
{
    $app = installed_app($id);
    if ($app['fileFound'] === false)
        throw new \RuntimeException("{$app['name']}'s file is missing: install it again in xe-market (what it saved stays).");
    return Tool::ClearCache($id, ['copy']);
}

/** Uninstalls one app and says how much room that gave back (its places and any shared PHP swept with it). */
function uninstall(string $id, bool $purge, bool $anyway): array
{
    $apps = installed_apps();
    $app = current(array_filter($apps, fn($a) => $a['id'] === $id)) ?: ['id' => $id, 'file' => ''];
    $before = Storage::Of($app)['total'] + Storage::SharedTotal();
    $out = Uninstall::Run($apps, $id, $purge, $anyway);
    clearstatcache();
    $left = Storage::Of($app);
    return ['out' => $out, 'freed' => max(0, $before - $left['total'] - Storage::SharedTotal()), 'left' => $left['total']];
}

if ($method === 'POST')
{
    $host = preg_replace('~:\d+$~', '', strtolower($_SERVER['HTTP_HOST'] ?? ''));
    if (($_SERVER['HTTP_X_XE_CONTROL'] ?? '') !== '1' || !in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true))
        json_out(['error' => 'Not from xe-control.'], 403);
    $b = body();
    ignore_user_abort(true);
    set_time_limit(0);
    try
    {
        match ($path) {
            '/api/settings/set' => json_out(['ok' => true, 'out' => Tool::Set(str_in($b, 'key'), str_in($b, 'value'))]),
            '/api/settings/env' => json_out(['ok' => true, 'out' => Tool::Env(str_in($b, 'name'), is_string($b['value'] ?? null) ? $b['value'] : null)]),
            '/api/settings/reset' => json_out(['ok' => true, 'out' => Tool::Reset()]),
            '/api/runtime/default' => json_out(['ok' => true, 'out' => Tool::MakeDefault(str_in($b, 'name'))]),
            '/api/runtime/detect' => json_out(['ok' => true, 'out' => Tool::Detect()]),
            '/api/command/forget' => json_out(['ok' => true, 'out' => Tool::Forget(str_in($b, 'version'))]),
            '/api/runtime/fetch' => json_out(['ok' => true, 'out' => Tool::Fetch(str_in($b, 'version'))]),
            '/api/cache/clear' => json_out(['ok' => true] + Tool::ClearCache(installed_app(str_in($b, 'id'))['id'], is_array($b['keys'] ?? null) ? $b['keys'] : [])),
            '/api/repair' => json_out(['ok' => true] + repair(str_in($b, 'id'))),
            '/api/stop' => json_out(['ok' => true] + Tool::Stop(installed_app(str_in($b, 'id'))['id'], !empty($b['force']))),
            '/api/uninstall' => json_out(['ok' => true] + uninstall(str_in($b, 'id'), !empty($b['purge']), !empty($b['anyway']))),
            '/api/update' => json_out(['ok' => true] + Tool::Update(str_in($b, 'version') ?: null)),
            '/api/open-market' => json_out(($f = market_file()) !== null && Proc::Start($f) ? ['ok' => true] : ['error' => 'xe-market isn\'t installed here.'], $f ? 200 : 422),
            default => json_out(['error' => 'Not found'], 404),
        };
    }
    catch (\InvalidArgumentException | \RuntimeException $e)
    {
        json_out(['error' => $e->getMessage()], 422);
    }
}

if ($path === '/api/state')
{
    $info = Tool::Info();
    $latest = $releases->Latest(!empty($_GET['fresh']));
    $update = !empty($info['version']) && !empty($latest['version']) && Releases::Compare($latest['version'], $info['version']) > 0;
    $apps = Tool::Apps($info, !empty($latest['version']) ? ltrim((string)$latest['version'], 'v') : null);
    json_out(['tool' => $info, 'latest' => $latest, 'update' => $update, 'control' => own_version(), 'market' => market_file() !== null,
        'apps' => $apps, 'commands' => Tool::Commands($info, $apps), 'fetchable' => Tool::FETCHABLE, 'self' => Desktop::Id() ?: null,
        'windows' => Places::IsWindows()]);
}

if ($path === '/api/storage')
{
    try
    {
        $apps = installed_apps();
        $sizes = [];
        foreach ($apps as $a)
            $sizes[$a['id']] = Storage::Of($a);
        json_out(['apps' => $sizes, 'shared' => Storage::Shared(array_column($apps, 'id'))]);
    }
    catch (\RuntimeException $e)
    {
        json_out(['error' => $e->getMessage()], 422);
    }
}

if ($path === '/api/icon')
{
    $file = Tool::Icon(Tool::Info(), (string)($_GET['id'] ?? ''));
    if ($file === null)
    {
        http_response_code(404);
        exit;
    }
    $svg = str_ends_with($file, '.svg');
    header('Content-Type: ' . ($svg ? 'image/svg+xml' : 'image/png'));
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: sandbox');
    header('Cache-Control: max-age=600');
    readfile($file);
    exit;
}

if ($path === '/api/cache')
{
    try
    {
        json_out(Tool::Cache(installed_app((string)($_GET['id'] ?? ''))['id']));
    }
    catch (\InvalidArgumentException | \RuntimeException $e)
    {
        json_out(['error' => $e->getMessage()], 422);
    }
}

if ($path === '/api/doctor')
{
    try
    {
        json_out(['lines' => Tool::Doctor()]);
    }
    catch (\RuntimeException $e)
    {
        json_out(['error' => $e->getMessage()], 422);
    }
}

if ($path === '/api/phpinfo')
{
    try
    {
        json_out(['text' => Tool::PhpInfo((string)($_GET['name'] ?? ''))]);
    }
    catch (\InvalidArgumentException | \RuntimeException $e)
    {
        json_out(['error' => $e->getMessage()], 422);
    }
}

if ($path === '/' || $path === '/index.php')
{
    $page = dirname(__DIR__) . '/build/index.php';
    if (!is_file($page))
    {
        http_response_code(500);
        echo 'Run composer build first.';
        exit;
    }
    header('Content-Security-Policy: default-src \'self\'; img-src \'self\' data:; style-src \'self\'; script-src \'self\'');
    (new AssemblyLoader(dirname(__DIR__) . '/build', new PhpImporter()))->Context('index')->Execute();
    exit;
}

http_response_code(404);
echo 'Not found';
