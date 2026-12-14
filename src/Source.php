<?php

declare(strict_types=1);

namespace Ad5\RichPhpChatwork;

use Throwable;

/**
 * アプリのソースの場所。base_path() から見た相対パスにし、vendor とアプリの外を見分ける
 */
final class Source
{
    /**
     * アプリの行に選ばない段の既定（app_line_skip）。入口とミドルウェアは原因を指さない（$next を呼んだ所になる）
     */
    public const DEFAULT_SKIP = ['artisan', 'public/index.php', 'app/Http/Middleware/'];

    /**
     * @param list<string> $skip アプリの行に選ばない段。/ で終われば相対パスの頭、:: を含めば「クラス::メソッド」（その中の段）、ほかは相対パスそのもの。
     *                           当たる段はアプリの行・間引きの鍵・前後のコードで vendor と同じに扱う（呼び出しの並びには残る）
     */
    public function __construct(private readonly string $basePath, private readonly array $skip = self::DEFAULT_SKIP)
    {
    }

    public function base(): string
    {
        return $this->basePath;
    }

    public function relative(string $path): string
    {
        $base = $this->basePath . DIRECTORY_SEPARATOR;

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    /**
     * 文字の中のどこにあっても、base_path() を外して相対パスにする（文言・クロージャの名前）
     */
    public function relativeIn(string $text): string
    {
        return str_replace($this->basePath . DIRECTORY_SEPARATOR, '', $text);
    }

    /**
     * アプリのコード。vendor とコンパイル済みのビュー（中身が読めない）は外す
     */
    public function isApp(string $path): bool
    {
        $base = $this->basePath . DIRECTORY_SEPARATOR;

        return str_starts_with($path, $base) && ! $this->isVendor($this->relative($path)) && ! $this->isCompiledView($this->relative($path));
    }

    public function isVendor(string $relative): bool
    {
        return str_starts_with($relative, 'vendor/');
    }

    public function isCompiledView(string $relative): bool
    {
        return str_starts_with($relative, 'storage/framework/views/');
    }

    /**
     * 例外の場所がアプリならそこ、vendor の中なら道筋をたどって最初に出てくるアプリの段
     *
     * @return array{file: string, line: int}|null
     */
    public function appLocation(Throwable $e): ?array
    {
        if ($this->isAppLine($e->getFile(), self::enclosing($e->getTrace(), 0))) {
            return ['file' => $e->getFile(), 'line' => $e->getLine()];
        }

        return $this->firstAppFrame($e->getTrace());
    }

    /**
     * 本文の「アプリの行」。TypeError の called in は呼び出した側にする。$view は包んだビュー（アプリの段が無いときに添える）
     */
    public function appLine(Throwable $e, ?string $view): AppLine
    {
        $thrown = basename($e->getFile()) . ':' . $e->getLine();
        $trace = $e->getTrace();

        if ($e instanceof \TypeError && str_contains($e->getMessage(), 'called in') && isset($trace[0]['file'], $trace[0]['line']) && $this->isAppLine($trace[0]['file'], self::enclosing($trace, 1))) {
            return new AppLine($trace[0]['file'], $trace[0]['line'], $this->relative($trace[0]['file']) . ':' . $trace[0]['line'] . "（定義は {$thrown}）");
        }

        if ($this->isAppLine($e->getFile(), self::enclosing($trace, 0))) {
            return new AppLine($e->getFile(), $e->getLine(), $this->relative($e->getFile()) . ':' . $e->getLine());
        }

        $relative = $this->relative($e->getFile());
        $where = match (true) {
            $this->isVendor($relative) => "vendor の {$thrown} で投げた",
            $this->isCompiledView($relative) && $view !== null => "ビュー {$view} の中で投げた",
            default => "{$thrown} で投げた",
        };

        $frame = $this->firstAppFrame($trace);
        if ($frame !== null) {
            return new AppLine($frame['file'], $frame['line'], $this->relative($frame['file']) . ':' . $frame['line'] . "（{$where}）");
        }

        return new AppLine(null, null, $view !== null ? "無し（ビュー {$view} の中）" : "無し（{$where}）");
    }

    /**
     * @param list<array<string, mixed>> $trace
     *
     * @return array{file: string, line: int}|null
     */
    private function firstAppFrame(array $trace): ?array
    {
        // 型を絞った段（file と line がある）を返り値まで保つため、ループで書く
        foreach ($trace as $index => $frame) {
            $file = $frame['file'] ?? null;
            $line = $frame['line'] ?? null;
            if (is_string($file) && is_int($line) && $this->isAppLine($file, self::enclosing($trace, $index + 1))) {
                return ['file' => $file, 'line' => $line];
            }
        }

        return null;
    }

    /**
     * アプリの行に選べる場所か。アプリのコードで、app_line_skip のどれにも当たらない
     *
     * @param ?string $enclosing その場所を含む関数（クラス::メソッド）
     */
    private function isAppLine(string $path, ?string $enclosing): bool
    {
        if (! $this->isApp($path)) {
            return false;
        }

        $relative = $this->relative($path);
        foreach ($this->skip as $rule) {
            $hit = match (true) {
                str_contains($rule, '::') => $enclosing !== null && ($enclosing === $rule || str_ends_with($enclosing, '\\' . $rule)),
                str_ends_with($rule, '/') => str_starts_with($relative, $rule),
                default => $relative === $rule,
            };
            if ($hit) {
                return false;
            }
        }

        return true;
    }

    /**
     * 呼び出しの並びの $index 段目の関数（クラス::メソッド）。段 i の場所（file:line）は、段 i+1 の関数の中にある（投げた場所は段 0 の関数の中）
     *
     * @param list<array<string, mixed>> $trace
     */
    private static function enclosing(array $trace, int $index): ?string
    {
        $frame = $trace[$index] ?? null;
        $class = $frame['class'] ?? null;
        $function = $frame['function'] ?? null;

        return is_string($class) && is_string($function) ? "{$class}::{$function}" : null;
    }
}
