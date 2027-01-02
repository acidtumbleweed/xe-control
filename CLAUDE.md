# xe-control: notes for Claude

phpxe-desktop's control panel, a phpxe-desktop app that comes with it (installed by phpxe-desktop's install.sh like
xe-market; xe-market updates it and refuses to uninstall it). README.md has the map. PHP 8.2+, phpxe templates (pages/,
components/ → build/ by `composer build`), plain JS in public/js/control.js. No framework, no settings of its own.

- **Everything goes through the phpxe-desktop command** (`Tool`): never write phpxe-desktop's files (settings.json,
  runtimes.json, the binary) from PHP. Values are checked here (`CHOICES`, `BACKENDS`, `EnvNameOk`/`ENV_PREFIXES`,
  runtime names, versions) AND by the command. Keep `CHOICES`/`ENV_PREFIXES` in step with launcher/src/settings.rs;
  a new option = settings.rs first, then `Tool`, control.js `OPTIONS`, the README table.
- `Tool::Info` = `info --json` (its keys are phpxe-desktop's contract; stdout carries stderr, so the JSON is cut out);
  an older phpxe-desktop = `old` + version only. The command is found in the install places, then the PATH
  (`Phpxe\Desktop\Places::BinDir`/`Which`: ~/.local/bin and /usr/local/bin, or `%LOCALAPPDATA%\phpxe-desktop\bin` and
  Program Files on Windows; env `XECONTROL_TOOL`, `Tool::$path` in tests). Updating one installed for everyone is
  refused with the sudo command (Windows: a PowerShell window run as administrator). **Both systems**: every folder
  comes from `Places` (`Storage`'s roots, xe-market's file through `Places::Installed`), the empty file is
  `Places::Null()`, starting xe-market goes through `Desktop::Start` (the launcher: on Windows a program PHP starts
  itself dies with the app), and the page reads `windows` from /api/state for its wording (`sudo()`).
- **Apps** = `Tool::Apps($info, $newest)` over `info --json` `apps` (null = an older command): per need a `fix`
  (update | market | null), for a system app whose PHP doesn't fit `Packages::For` (distro family from os-release;
  only `[a-z0-9_]` extension names reach the command text, which is only shown/copied, never run). `Range` = a copy of
  xe-market's (phpxe-desktop's version.rs rules). `Tool::FETCHABLE` = the versions the Static PHP workflow builds.
- **Installed apps: room + Uninstall** = GET /api/storage (`Storage`, a read-only copy of xe-market's: keep them alike)
  + POST /api/uninstall {id, purge, anyway} → `Uninstall::Run` over a fresh `Tool::Apps` (an id, never a path from the
  page): the app's own `<file> --uninstall [--purge]` (console: `--phpxe-*`); refused for `BUILTIN` (xe-market's
  `Apps::SYSTEM`), installs for everyone (the sudo command), a missing file, and apps others need (`neededBy`) unless
  `anyway`. xe-control never deletes an app's files itself. The page measures before/after (+ `SharedTotal`) for "freed".
- **Apps list** = one line per app (`appIcon`, `marks`: `Tool::Checks` = file (only when `info --json` has `fileFound`),
  needs, php, each with a `detail` for the hover tip), details on a click (`state.open`). Icons = GET /api/icon?id= of
  the hicolor file `info --json` names (`Tool::IconOk`: only `<…>/icons/hicolor/<size>/apps/<id>.png|svg`; svg with
  `CSP: sandbox`). **Clean up / Repair** = `Tool::Cache/ClearCache` → `phpxe-desktop cache <id> --json [--clear a,b]`
  (part keys checked against `PART`; an id of an installed app only); Repair = clearing `copy` (refused with the
  file missing: xe-market). The dialog = `[data-dialog]` (`dialog()`/`closeDialog()`). **Stop** = POST /api/stop
  {id, force} → `Tool::Stop` → `phpxe-desktop stop <id> --json [--force]` (asked through its control socket, then
  SIGTERM, force = SIGKILL; refused for `PHPXE_APP_ID`, xe-control itself; an older command = "update" message);
  `stopButton()` in the details, the Clean up/Repair warnings (reopened with `fresh(a)` after) and the uninstall box;
  `running` comes from `info --json` (phpxe-desktop's `.running` marks: tray apps count as running).
- **Command versions** = `Tool::Commands($info, $apps)` over `info --json` `commands` (shared + kept beside it, each with
  the apps it serves, as phpxe-desktop's `requires::command_for` picks); `Forget` = `update --forget` (only unused ones offered).
- **Programs** = `Proc` (argv, never a shell; `Env()` drops PHPXE_* except PHPXE_SETTINGS, and our bundled PHP's
  settings). HTTP = `Http` (https only; tests set `Http::$transport`). GitHub release text is shown with textContent.
- The page builds DOM with `h()` (textContent), never innerHTML; CSP self only. POSTs need `X-Xe-Control: 1` + a local
  Host. Check new screens in dark and light.
- Tests (must stay green): `composer test` (with `PHPXE_DESKTOP=<phpxe-desktop ≥0.5.3>` it also runs the real command
  and the routes on php -S, Linux only; on Windows too: USERPROFILE/APPDATA/LOCALAPPDATA/ProgramData/ProgramFiles point under the temp folder as HOME/XDG_* do, and the run stops before any test when `Places::ToolConfig()`/`AppsDir()` aren't under it (a test must never touch this computer's phpxe-desktop); a test that needs a POSIX shell or Linux's layout is declared with `linux_test()` and left out on Windows, counted in the summary. The stand-in programs are shell scripts made by `fake($file, $script,
  $emulation)`: on Windows, or with `XECONTROL_TEST_EMULATE=1` on Linux, `Proc::$runner` answers their runs with the
  PHP closure instead, so run the suite both ways after changing a stub). Browser checks with Playwright against
  `XECONTROL_TOOL=… XECONTROL_CACHE=… PHPXE_SETTINGS=… php -S 127.0.0.1:8190 -t public public/index.php`.
- Releases as xe-market's: tag `v<version>` = phpxe-desktop.json's version; signed with PHPXE_SIGNING_KEY, packed.
- **The phpxe-desktop PHP library comes from composer.lock**, not from the untracked vendor/ folder: a change that needs newer
  `php/src` code (`Places`, `Desktop::Start`…) needs `composer update acidtumbleweed/phpxe-desktop` and the lock committed
  before the release, else the built app throws "Class … not found" while the checkout works.
- **Output read as data is kept whole**: `Proc::Run` keeps the last `Proc::KEEP` bytes (a message); an answer that is parsed (`info --json`, `cache --json`) passes `Proc::KEEP_DATA`. Cut short, `info` read as "older than xe-control" once a dozen apps were installed.
