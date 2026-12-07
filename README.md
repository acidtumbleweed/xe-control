# xe-control

[phpxe-desktop](https://github.com/acidtumbleweed/phpxe-desktop)'s control panel: update phpxe-desktop, set how app
windows draw (workarounds for graphics drivers and video), see and inspect the PHPs apps use, and check that everything
an app needs is in place. It's a phpxe-desktop app itself, and it comes with phpxe-desktop, like xe-market: the
installer puts both on your computer. xe-market updates them but never removes them.

## What it does

- **Overview**: the phpxe-desktop command here (version, where it is) against its newest release on GitHub, with
  **Update** (the release is downloaded and checked against its `.sha256` by `phpxe-desktop update`); one installed for
  everyone (/usr/local/bin) says to update it with sudo in a terminal. Cards for app windows, PHP and xe-control itself
  (updated in xe-market: **Open xe-market**).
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
- **PHP**: the PHPs on this computer (**Make default**, **Look for PHPs**) and the ones kept to bundle into apps you
  build, each with **PHP info** (`php -i`, run as apps run it, with a find box).
- **Check-up**: `phpxe-desktop doctor`, line by line.

xe-control never edits phpxe-desktop's files itself: everything goes through the `phpxe-desktop` command (`info --json`,
`settings set|env|reset`, `runtime info|default|detect`, `update`, `doctor`), which checks what it's given again. An
older phpxe-desktop without `info` shows its version and offers the update.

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
| `src/Releases.php` | phpxe-desktop's newest release (GitHub's API, cached 6 hours) |
| `src/Http.php`, `src/Proc.php` | Downloads (https only), programs (argv, clean environment) |
| `bin/release.sh`, `.github/workflows/release.yml` | Releases: one signed, packed file per architecture on a `v*` tag |

## Releases

Push a tag `v<version>` (the same as `phpxe-desktop.json`'s `"version"`): GitHub Actions builds
`xe-control-linux-x86_64` and `-aarch64` with their own PHP and attaches them to a release, packed and, with the
repository secret `PHPXE_SIGNING_KEY`, signed (endorsements from the variable `PHPXE_SIGNING_ENDORSEMENTS`).
