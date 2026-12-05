<?php

declare(strict_types=1);

namespace App\Services\Ssh;

/**
 * Decides whether a host may be reached over SSH. spatie/ssh runs the command on the panel
 * itself for "local", "localhost" and "127.0.0.1", so the panel host must never be a target.
 */
final class SshTarget
{
    public const string USER_PATTERN = '/^[a-z_][a-z0-9_-]{0,31}$/';

    public const string HEREDOC_DELIMITER = 'EOF-SPATIE-SSH';

    private const string NAME_PATTERN = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/i';

    public static function hostProblem(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPanelAddress($host) ? 'The hostname may not point at this panel.' : null;
        }

        // The last label has to start with a letter, so numeric forms such as 127.1 or
        // 0x7f000001, which the resolver reads as loopback addresses, are not names.
        if (preg_match(self::NAME_PATTERN, $host) !== 1) {
            return 'The hostname must be an IP address or a valid host name.';
        }

        $name = strtolower(rtrim($host, '.'));

        if (in_array($name, ['local', 'localhost', self::panelName()], true) || str_ends_with($name, '.localhost')) {
            return 'The hostname may not point at this panel.';
        }

        return null;
    }

    public static function resolvesToPanel(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPanelAddress($host);
        }

        $addresses = gethostbynamel($host);

        if ($addresses === false) {
            return false;
        }

        foreach ($addresses as $address) {
            if (self::isPanelAddress($address)) {
                return true;
            }
        }

        return false;
    }

    public static function commandEndsHeredoc(string $command): bool
    {
        return preg_match('/^'.preg_quote(self::HEREDOC_DELIMITER, '/').'$/m', $command) === 1;
    }

    private static function isPanelAddress(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        $panel = self::panelName();
        $panelAddresses = $panel === '' ? [] : (gethostbynamel($panel) ?: []);

        return in_array($ip, $panelAddresses, true);
    }

    private static function panelName(): string
    {
        $url = config('app.url');

        return strtolower((string) parse_url(is_string($url) ? $url : '', PHP_URL_HOST));
    }
}
