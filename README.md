# xe-control

[phpxe-desktop](https://github.com/acidtumbleweed/phpxe-desktop)'s control panel: update phpxe-desktop, set how app
windows draw (workarounds for graphics drivers and video), see and inspect the PHPs apps use, and check that everything
an app needs is in place. It's a phpxe-desktop app itself, and it comes with phpxe-desktop, like xe-market: the
installer puts both on your computer. xe-market updates them but never removes them.

## What it does

- **Overview**: the phpxe-desktop command here (version, where it is) against its newest release on GitHub, with
  **Update** (the release is downloaded and checked against its `.sha256` by `phpxe-desktop update`); one installed for
  everyone (/usr/local/bin; Program Files on Windows) says to update it with sudo in a terminal (as administrator on
  Windows). Cards for app windows, PHP and xe-control itself (updated in xe-market: **Open xe-market**).
- **App windows**: the settings every app reads when its window opens (phpxe-desktop's `settings.json`):

  | Setting | Auto | Off sets |
  | --- | --- | --- |
  | DMA-BUF renderer | off when NVIDIA's own driver is loaded (it leaves video windows black or frozen) | `WEBKIT_DISABLE_DMABUF_RENDERER=1` |
  | Accelerated compositing | on | `WEBKIT_DISABLE_COMPOSITING_MODE=1` |
  | Hardware video decoding | on when there's a decoder | `GST_PLUGIN_FEATURE_RANK` = the hardware decoders `:NONE` |
  | Display backend | the desktop's | `GDK_BACKEND` = x11 / wayland |

  Plus **your own variables**: only graphics, media and toolkit ones (`WEBKIT_ GST_ GDK_ GTK_ GSK_ LIBGL_ MESA_ __GL_
  __NV_ __EGL_ LIBVA_ VDPAU_`), never ones that change how programs load. "What apps set now" lists every variable an
  app's window would get and why; a variable already set in your environment wins. Apps built with phpxe-desktop
  0.5.3 or later read the settings (each app carries the launcher it was built with; 0.5.2 already turns DMA-BUF off
  with NVIDIA's driver).
- **phpxe-desktop versions** (Apps tab): the command and every version kept beside it for apps that need another, with the apps each serves; unused kept ones can be removed.
- **Apps**: every installed app and what it needs besides its own file (phpxe-desktop 0.5.7+ `info --json` `apps`):
  the `phpxe-desktop` command at some version (**Update phpxe-desktop** when the newest release fits), other apps
  (**Get it in xe-market**, which installs them at a version that fits), and for apps that use this computer's PHP the
  PHP they'd get, or why none fits with the distribution's packages to install (`apt`, `dnf`, `pacman`, `zypper`; a
  **Copy** button: xe-control never runs sudo) and **Look for PHPs** afterwards. Overview says which apps need something.
- **Installed apps, their size, Uninstall** (Apps tab), like a control panel's "Uninstall a program": each app's room
  on disk (its file, the copy it runs from, cache, what it saved, and the shared PHP it uses, counted once in the total),
  ordered by what needs something, name or size. **Uninstall…** asks first: keep what it saved (installing it again picks
  up where you left off) or delete that too; it warns when other apps need it. The app uninstalls itself
  (`<file> --uninstall [--purge]`), and the page says how much room came back. Apps that come with phpxe-desktop
  (xe-market, xe-control, xe-widget) stay; one installed for everyone shows the `sudo` command to copy.
  Each app is one line: its icon (as installed; else its first letter), name, version, size and status marks (✓/✗ for
  its file, what it needs, its PHP; hover or focus one for what's missing). A click opens the details and the buttons.
- **Stop** (in a running app's details, and where Clean up, Repair and Uninstall say an app is running): the app is
  asked to quit, the way its tray menu's Quit does, and ended if it doesn't answer; **Force stop** kills one that
  still won't go. Apps that keep running in the tray after their window closes (xe-agent, xe-widget) are still
  running until stopped. Through `phpxe-desktop stop <id>` (its newest release); xe-control never stops itself.
- **Clean up…** (phpxe-desktop 0.5.23+, `phpxe-desktop cache <id>`): what the app keeps in its cache folder, part by part
  with sizes and what clearing each means: the unpacked app, the windows' web cache, logs, the things the app lists
  itself (manifest `cache`: label, about, `keep`), saved page data (sign-ins, settings) and other files. Parts marked
  better kept, and the unpacked app, start unticked; nothing clears while the app runs.
- **Repair…**: removes the copy the app runs from, so its next start unpacks a fresh one from its file (what it saved
  stays). With its file gone, it sends you to xe-market to install it again (which downloads and checks it afresh).
- **PHP**: the PHPs on this computer (**Make default**, **Look for PHPs**) and the ones kept to bundle into apps you
  build, each with **PHP info** (`php -i`, run as apps run it, with a find box), and **Download a PHP to bundle**
  (`runtime fetch 8.4|8.3`: the static PHPs phpxe-desktop's workflow builds, checked against their .sha256).
- **Check-up**: `phpxe-desktop doctor`, line by line.

xe-control never edits phpxe-desktop's files itself: everything goes through the `phpxe-desktop` command (`info --json`,
`settings set|env|reset`, `runtime info|default|detect`, `update`, `doctor`, `cache`), which checks what it's given again; an
app is uninstalled by its own file. An
older phpxe-desktop without `info` shows its version and offers the update.

## On Windows

xe-control comes with phpxe-desktop's installer and is in the Start Menu. What differs:

- **Overview** updates the `phpxe-desktop` command in `%LOCALAPPDATA%\phpxe-desktop\bin`; one installed for everyone
  (Program Files) is updated from an administrator's PowerShell with the installer.
- **App windows**: the settings are for Linux's WebKitGTK (DMA-BUF, compositing, video decoding, backend). Windows
  draws with WebView2 and ignores them; environment variables for apps still apply.
- **PHP** lists the PHPs registered in `%APPDATA%\phpxe-desktop\runtimes.json` and the ones apps carry
  (`%LOCALAPPDATA%\phpxe-desktop\runtimes`); downloads come from phpxe-desktop's runtimes index (`x86_64-windows`).
- **Apps**: Stop ends an app's processes (`phpxe-desktop stop`), uninstall takes back its Start Menu entry, command
  and registered file types.
- A PHP that vanished or a download that's refused is usually security software, not xe-control:
  [phpxe-desktop's Windows guide](https://github.com/acidtumbleweed/phpxe-desktop/blob/main/docs/WINDOWS.md#security-software) has the signs and the fixes.

## Develop

```bash
composer install
composer build                                    # pages/ → build/
composer test                                     # php tests/run.php (PHPXE_DESKTOP=<file> for a real one)
php -S 127.0.0.1:8190 -t public public/index.php   # in a browser
phpxe-desktop run .                               # in a window
```

In a browser, env `XECONTROL_TOOL` names the phpxe-desktop to use, `XECONTROL_CACHE` the cache folder and
`PHPXE_SETTINGS` the settings file (so trying it doesn't change your own).

| Path | What |
| --- | --- |
| `public/index.php` | The front controller: the page and `/api/*` (POSTs need header `X-Xe-Control: 1` and a local Host) |
| `public/js/control.js`, `public/app.css` | The page (Overview, App windows, PHP, Check-up, PHP info) |
| `pages/`, `components/` | phpxe templates (`composer build` → `build/`) |
| `src/Tool.php` | The phpxe-desktop command: finding it, every call, values checked before it runs |
| `src/Storage.php`, `src/Uninstall.php` | Room an installed app takes (a copy of xe-market's, read only); uninstalling through the app's own file |
| `src/Releases.php` | phpxe-desktop's newest release (GitHub's API, cached 6 hours) |
| `src/Http.php`, `src/Proc.php` | Downloads (https only), programs (argv, clean environment) |
| `bin/release.sh`, `.github/workflows/release.yml` | Releases: one signed, packed file per architecture on a `v*` tag |

## Releases

Push a tag `v<version>` (the same as `phpxe-desktop.json`'s `"version"`): GitHub Actions builds
`xe-control-linux-x86_64` and `-aarch64` with their own PHP and attaches them to a release, packed and, with the
repository secret `PHPXE_SIGNING_KEY`, signed (endorsements from the variable `PHPXE_SIGNING_ENDORSEMENTS`).
