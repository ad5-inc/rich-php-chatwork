<?php

declare(strict_types=1);

namespace Ad5\RichPhpChatwork\Tests;

use Ad5\RichPhpChatwork\Source;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * アプリの行の選び方。app_line_skip に当たる段（入口・ミドルウェア・例外を作るだけの関数）は飛ばし、原因に近いアプリの段を指す
 */
final class SourceTest extends TestCase
{
    private const BASE = '/srv/probe-app';

    #[Test]
    public function 既定ではミドルウェアとartisanとpublic_index_phpを飛ばす(): void
    {
        $e = $this->thrownAt('vendor/laravel/framework/src/Illuminate/Pipeline/Pipeline.php', 10, [
            $this->frame('app/Http/Middleware/AddProbeHeader.php', 24, 'Illuminate\Pipeline\Pipeline', '{closure}'),
            $this->frame('app/Policies/FilePolicy.php', 43, 'App\Http\Middleware\AddProbeHeader', 'handle'),
            $this->frame('public/index.php', 20, 'Illuminate\Foundation\Http\Kernel', 'handle'),
        ]);

        $line = new Source(self::BASE)->appLine($e, null);

        $this->assertSame(self::BASE . '/app/Policies/FilePolicy.php', $line->file);
        $this->assertSame(43, $line->line);
        $this->assertSame('app/Policies/FilePolicy.php:43（vendor の Pipeline.php:10 で投げた）', $line->text);
    }

    #[Test]
    public function 飛ばす段しか無ければ_アプリの行は無し(): void
    {
        $e = $this->thrownAt('vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleRunCommand.php', 209, [
            $this->frame('artisan', 16, 'Illuminate\Foundation\Application', 'handleCommand'),
        ]);

        $line = new Source(self::BASE)->appLine($e, null);

        $this->assertNull($line->file);
        $this->assertSame('無し（vendor の ScheduleRunCommand.php:209 で投げた）', $line->text);
    }

    #[Test]
    public function パスの頭を足すと_アプリの中で投げた段も飛ばす(): void
    {
        $e = $this->thrownAt('app/Support/Database/MaskedMariaDbConnection.php', 23, [
            $this->frame('app/Policies/FilePolicy.php', 43, 'App\Support\Database\MaskedMariaDbConnection', 'select'),
        ]);

        $line = new Source(self::BASE, ['app/Support/Database/'])->appLine($e, null);

        $this->assertSame('app/Policies/FilePolicy.php:43（MaskedMariaDbConnection.php:23 で投げた）', $line->text);
        $this->assertSame(['file' => self::BASE . '/app/Policies/FilePolicy.php', 'line' => 43], new Source(self::BASE, ['app/Support/Database/'])->appLocation($e));
    }

    #[Test]
    public function クラスとメソッドを書くと_その中の段を飛ばす(): void
    {
        // 投げた場所（NoticeFailedException.php:30）は reportFailure の中。呼んだ側（ProbeService.php:12）を指す
        $e = $this->thrownAt('app/Exceptions/NoticeFailedException.php', 30, [
            $this->frame('app/Services/ProbeService.php', 12, 'App\Exceptions\NoticeFailedException', 'reportFailure'),
            $this->frame('app/Http/Controllers/ProbeController.php', 8, 'App\Services\ProbeService', 'run'),
        ]);

        $short = new Source(self::BASE, ['NoticeFailedException::reportFailure'])->appLine($e, null);
        $full = new Source(self::BASE, ['App\Exceptions\NoticeFailedException::reportFailure'])->appLine($e, null);

        $this->assertSame('app/Services/ProbeService.php:12（NoticeFailedException.php:30 で投げた）', $short->text);
        $this->assertSame($short->text, $full->text);
    }

    #[Test]
    public function 空の一覧にすると_何も飛ばさない(): void
    {
        $e = $this->thrownAt('vendor/laravel/framework/src/Illuminate/Pipeline/Pipeline.php', 10, [
            $this->frame('app/Http/Middleware/AddProbeHeader.php', 24, 'Illuminate\Pipeline\Pipeline', '{closure}'),
        ]);

        $this->assertSame('app/Http/Middleware/AddProbeHeader.php:24（vendor の Pipeline.php:10 で投げた）', new Source(self::BASE, [])->appLine($e, null)->text);
    }

    #[Test]
    public function 設定のapp_line_skipを使う(): void
    {
        config(['rich-chatwork.app_line_skip' => ['app/Support/Database/']]);
        $this->app?->forgetInstance(Source::class);
        $source = $this->app?->make(Source::class) ?? $this->fail('アプリが無い');
        $base = $source->base();
        $e = self::fabricate(new RuntimeException('probe'), $base . '/app/Support/Database/MaskedMariaDbConnection.php', 23, [
            ['file' => $base . '/app/Policies/FilePolicy.php', 'line' => 43, 'class' => 'App\Support\Database\MaskedMariaDbConnection', 'function' => 'select'],
        ]);

        $this->assertSame($base . '/app/Policies/FilePolicy.php', $source->appLine($e, null)->file);
    }

    /**
     * @param list<array<string, mixed>> $trace
     */
    private function thrownAt(string $file, int $line, array $trace): RuntimeException
    {
        return self::fabricate(new RuntimeException('probe'), self::BASE . '/' . $file, $line, $trace);
    }

    /**
     * @return array<string, mixed>
     */
    private function frame(string $file, int $line, string $class, string $function): array
    {
        return ['file' => self::BASE . '/' . $file, 'line' => $line, 'class' => $class, 'function' => $function];
    }
}
