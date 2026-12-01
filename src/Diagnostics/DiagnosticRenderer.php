<?php

declare(strict_types=1);

namespace Sloyka\Http\Diagnostics;

/*
 * Only trusted source metadata and fixed messages; no raw exception dump.
 */
final readonly class DiagnosticRenderer
{
    private ?string $root;

    public function __construct(string $root)
    {
        $canonical = $root === '' ? false : realpath($root);
        $this->root = $canonical !== false && $canonical !== '/' && is_dir($canonical) ? $canonical : null;
    }

    public function render(\Throwable $error): string
    {
        $class = $error::class;
        if (
            strlen($class) > 160
            || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $class) !== 1
        ) {
            $class = 'Exception (class unavailable)';
        }
        $message = self::message($error);
        $location = $this->location($error->getFile(), $error->getLine());
        $frames = [];
        foreach (array_slice($error->getTrace(), 0, 12) as $frame) {
            $file = $frame['file'] ?? null;
            $line = $frame['line'] ?? null;
            if (is_string($file) && is_int($line)) {
                $frames[] = '<li><code>' . self::escape($this->location($file, $line)) . '</code></li>';
            }
        }
        $class = self::escape($class);
        $message = self::escape($message);
        $location = self::escape($location);
        $trace = implode('', $frames);

        return <<<HTML
            <!doctype html>
            <html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Application exception</title>
            <style>body{font:16px/1.6 system-ui,sans-serif;max-width:60rem;margin:3rem auto;padding:0 1.5rem;color:#20242a;background:#fafafa}h1{line-height:1.2;overflow-wrap:anywhere}code{overflow-wrap:anywhere}small{color:#555}section{border-top:1px solid #ccc;padding-top:1rem}li{margin:.4rem 0}</style></head>
            <body><small>Sloyka · Local diagnostics · HTTP 500</small><h1>{$class}</h1><p>{$message}</p>
            <p><code>{$location}</code></p><section><h2>Stack locations</h2><ol>{$trace}</ol><p>Arguments, arbitrary exception messages and external paths are omitted.</p></section></body></html>
            HTML;
    }

    private static function message(\Throwable $error): string
    {
        /* Match fixed framework messages; do not interpolate or echo arbitrary content. */
        return match ($error->getMessage()) {
            'Deferred responses are not supported.' => 'Deferred responses are not supported.',
            'Unexpected SAPI output or headers before response.' => 'Unexpected SAPI output or headers before response.',
            'Prepared response boundary must preserve the prepared response, status and body.' => 'Prepared response boundary must preserve the prepared response, status and body.',
            'Unknown page or mismatched props contract.' => 'Unknown page or mismatched props contract.',
            'Routes file is not readable.' => 'Routes file is not readable.',
            'Expected inactive native files session.' => 'Expected inactive native files session.',
            'Session abort failed.' => 'Session abort failed.',
            'Invalid result resolver.' => 'Invalid result resolver.',
            default => 'Exception message omitted. Inspect the indicated source location.',
        };
    }

    private function location(string $file, int $line): string
    {
        if (
            $this->root === null
            || strlen($file) > 4096
            || !str_starts_with($file, $this->root . '/')
            || $line < 1
            || $line > 10_000_000
            || realpath($file) !== $file
            || !is_file($file)
        ) {
            return '[external or unavailable source]';
        }
        $relative = substr($file, strlen($this->root) + 1);
        if (
            strlen($relative) > 200
            || preg_match('~^(?:[A-Za-z0-9_][A-Za-z0-9_.-]*/)*[A-Za-z0-9_][A-Za-z0-9_.-]*\.php$~D', $relative) !== 1
        ) {
            return '[external or unavailable source]';
        }

        return "$relative:$line";
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
