<?php

namespace XeControl;

/**
 * Removing an installed app, like a control panel's "Uninstall a program": the app's own file does it
 * (`<file> --uninstall [--purge]`, `--phpxe-uninstall [--phpxe-purge]` for console apps), which takes away exactly
 * what its install added (recorded by phpxe-desktop) and, from phpxe-desktop 0.5.22, the copies it ran from. xe-control
 * never deletes an app's files itself. Which app = an id looked up in `info --json` again, never a path from the page.
 */
final class Uninstall
{
    /** Apps that come with phpxe-desktop (xe-market's Apps::SYSTEM): they stay, and xe-market keeps them up to date. */
    public const BUILTIN = ['com.acidtumbleweed.xemarket', 'com.acidtumbleweed.xecontrol', 'com.acidtumbleweed.xewidget'];

    /**
     * Uninstalls $id (one of Tool::Apps()); $purge also removes what it saved. Throws when it can't or shouldn't:
     * it comes with phpxe-desktop, it's installed for everyone (the sudo command is in the message), its file is
     * gone, or other apps need it (unless $anyway). Returns what the app printed.
     */
    public static function Run(array $apps, string $id, bool $purge, bool $anyway): string
    {
        $app = null;
        foreach ($apps as $a)
            if (($a['id'] ?? null) === $id)
                $app = $a;
        if ($app === null)
            throw new \RuntimeException('That app isn\'t installed.');
        if (in_array($id, self::BUILTIN, true))
            throw new \RuntimeException("{$app['name']} comes with phpxe-desktop, so it stays: xe-market keeps it up to date.");
        $console = ($app['kind'] ?? '') === 'console';
        $flags = $console ? ['--phpxe-uninstall', '--phpxe-purge'] : ['--uninstall', '--purge'];
        if (!empty($app['system']))
            throw new \RuntimeException("It's installed for everyone: remove it as an administrator: " . (\Phpxe\Desktop\Places::IsWindows() ? '' : 'sudo ') . "{$app['file']} {$flags[0]}" . ($purge ? " {$flags[1]}" : ''));
        if (!$anyway && !empty($app['neededBy']))
            throw new \RuntimeException(implode(', ', $app['neededBy']) . (count($app['neededBy']) > 1 ? ' need ' : ' needs ') . "{$app['name']}: they'd stop working.");
        $file = (string)($app['file'] ?? '');
        if ($file === '' || !is_file($file))
            throw new \RuntimeException('Its file is gone, so it can\'t uninstall itself: xe-market removes what\'s left (Installed → Uninstall).');
        $r = Proc::Run(array_merge([$file, $flags[0]], $purge ? [$flags[1]] : []), 120);
        if ($r['code'] !== 0)
            throw new \RuntimeException('It didn\'t uninstall: ' . (trim($r['out']) ?: "exit code {$r['code']}"));
        return trim($r['out']);
    }
}
