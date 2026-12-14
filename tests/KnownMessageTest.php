<?php

declare(strict_types=1);

namespace Ad5\RichPhpChatwork\Tests;

use Ad5\RichPhpChatwork\KnownMessage;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use GuzzleHttp\TransferStats;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase as PlainTestCase;
use RuntimeException;

/**
 * 形の分かる例外の文言を、安全な部品だけで組み立て直す。元の文言は使わない
 */
final class KnownMessageTest extends PlainTestCase
{
    /** 例外に入れる値。組み立てた文言のどこにも出てはいけない */
    private const VALUES = ['probe-user', '10.0.0.1', 'db.internal', 'probe_db', 'probe-secret', 'probe-value'];

    #[Test]
    public function 値が長すぎるときは_PDOの文言をそのまま使いSQLを伏せる(): void
    {
        $e = $this->query('22001', 1406, 'String data, right truncated', "Data too long for column 'name' at row 1");

        $this->assertSame("SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'name' at row 1 (Connection: mysql, SQL: （ログ）)", KnownMessage::of($e));
    }

    /**
     * @return iterable<string, array{string, int, string, string, string}>
     */
    public static function allowedShapes(): iterable
    {
        yield '重複' => ['23000', 1062, 'Integrity constraint violation', "Duplicate entry 'probe-value' for key 'employees.code'", "Duplicate entry '（伏せた）' for key 'employees.code'"];
        yield '引用符を含む値' => ['23000', 1062, 'Integrity constraint violation', "Duplicate entry 'O'Probe-2026' for key 'employees.code'", "Duplicate entry '（伏せた）' for key 'employees.code'"];
        yield '値の形の誤り' => ['22007', 1292, 'Invalid datetime format', "Incorrect datetime value: 'probe-value' for column 'birthday' at row 1", "Incorrect datetime value: '（伏せた）' for column 'birthday' at row 1"];
        yield '切り詰め' => ['22007', 1292, 'Invalid datetime format', "Truncated incorrect DOUBLE value: 'probe-value'", "Truncated incorrect DOUBLE value: '（伏せた）'"];
        yield '列が無い' => ['42S22', 1054, 'Column not found', "Unknown column 'nme' in 'where clause'", "Unknown column 'nme' in 'where clause'"];
        yield '構文' => ['42000', 1064, 'Syntax error or access violation', "You have an error in your SQL syntax; check the manual for the right syntax to use near '= 'probe-secret'' at line 1", "You have an error in your SQL syntax; check the manual for the right syntax to use near '（伏せた）' at line 1"];
        yield '外部キー（名前だけ）' => ['23000', 1452, 'Integrity constraint violation', 'Cannot add or update a child row: a foreign key constraint fails (`probe_db`.`scores`, CONSTRAINT `fk` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`))', 'Cannot add or update a child row: a foreign key constraint fails (`{db}`.`scores`, CONSTRAINT `fk` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`))'];
        yield '外部キー（名前の外がある）' => ['23000', 1452, 'Integrity constraint violation', "Cannot add or update a child row: a foreign key constraint fails (`probe_db`.`scores`, CONSTRAINT `fk` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) probe-value')", 'Cannot add or update a child row: a foreign key constraint fails (（伏せた）)'];
        yield 'null' => ['23000', 1048, 'Integrity constraint violation', "Column 'name' cannot be null", "Column 'name' cannot be null"];
        yield '数値が範囲外' => ['22003', 1264, 'Numeric value out of range', "Out of range value for column 'score' at row 1", "Out of range value for column 'score' at row 1"];
        yield '既定値の無い列' => ['HY000', 1364, 'General error', "Field 'name' doesn't have a default value", "Field 'name' doesn't have a default value"];
        yield 'ロック待ちの時間切れ' => ['HY000', 1205, 'General error', 'Lock wait timeout exceeded; try restarting transaction', 'Lock wait timeout exceeded; try restarting transaction'];
        yield 'デッドロック' => ['40001', 1213, 'Serialization failure', 'Deadlock found when trying to get lock; try restarting transaction', 'Deadlock found when trying to get lock; try restarting transaction'];
        yield 'サブクエリが複数行' => ['21000', 1242, 'Cardinality violation', 'Subquery returns more than 1 row', 'Subquery returns more than 1 row'];
        yield '列の数の誤り' => ['21000', 1241, 'Cardinality violation', 'Operand should contain 1 column(s)', 'Operand should contain 1 column(s)'];
        yield '表が無い（db の名前は {db}）' => ['42S02', 1146, 'Base table or view not found', "Table 'probe_db.employees' doesn't exist", "Table '{db}.employees' doesn't exist"];
        yield '表が無い（does not）' => ['42S02', 1146, 'Base table or view not found', "Table 'probe_db.employees' does not exist", "Table '{db}.employees' does not exist"];
        yield '既定値の無い列（does not）' => ['HY000', 1364, 'General error', "Field 'name' does not have a default value", "Field 'name' does not have a default value"];
        yield '参照されている行（名前だけ）' => ['23000', 1451, 'Integrity constraint violation', 'Cannot delete or update a parent row: a foreign key constraint fails (`probe_db`.`scores`, CONSTRAINT `scores_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`))', 'Cannot delete or update a parent row: a foreign key constraint fails (`{db}`.`scores`, CONSTRAINT `scores_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`))'];
        yield '参照されている行（ON DELETE）' => ['23000', 1451, 'Integrity constraint violation', 'Cannot delete or update a parent row: a foreign key constraint fails (`probe_db`.`scores`, CONSTRAINT `fk` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE)', 'Cannot delete or update a parent row: a foreign key constraint fails (`{db}`.`scores`, CONSTRAINT `fk` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE)'];
        yield '問い合わせ中に切断' => ['HY000', 2013, 'General error', 'Lost connection to MySQL server during query', 'Lost connection to MySQL server during query'];
        yield '問い合わせの時間切れ' => ['HY000', 3024, 'General error', 'Query execution was interrupted, maximum statement execution time exceeded', 'Query execution was interrupted, maximum statement execution time exceeded'];
    }

    #[Test]
    #[DataProvider('allowedShapes')]
    public function 許可リストの形だけ_値を伏せて出す(string $state, int $driver, string $stateText, string $driverMessage, string $expected): void
    {
        $e = $this->query($state, $driver, $stateText, $driverMessage);

        $this->assertSame("SQLSTATE[{$state}]: {$stateText}: {$driver} {$expected} (Connection: mysql, SQL: （ログ）)", KnownMessage::of($e));
    }

    #[Test]
    public function 許可リストに無い形は_番号だけを出す(): void
    {
        $e = $this->query('42000', 1142, 'Syntax error or access violation', "SELECT command denied to user 'probe-user'@'10.0.0.1' for table 'secrets'");

        $message = KnownMessage::of($e);

        $this->assertSame('SQLSTATE[42000] ドライバー 1142（文言はログ） (Connection: mysql)', $message);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function connectionFailures(): iterable
    {
        yield '認証' => ['mysql', "SQLSTATE[HY000] [1045] Access denied for user 'probe-user'@'10.0.0.1' (using password: YES)", 'SQLSTATE[HY000] [1045] 認証に失敗（詳細はログ） (Connection: mysql)'];
        yield '名前が引けない' => ['mysql', 'SQLSTATE[HY000] [2002] php_network_getaddresses: getaddrinfo for db.internal failed: Name or service not known', 'SQLSTATE[HY000] [2002] 名前が引けない（詳細はログ） (Connection: mysql)'];
        yield '断られた' => ['mysql', 'SQLSTATE[HY000] [2002] Connection refused', 'SQLSTATE[HY000] [2002] 接続を断られた（詳細はログ） (Connection: mysql)'];
        yield '時間切れ' => ['mysql', 'SQLSTATE[HY000] [2002] Connection timed out', 'SQLSTATE[HY000] [2002] 接続の時間切れ（詳細はログ） (Connection: mysql)'];
        yield 'ソケットが無い' => ['mysql', 'SQLSTATE[HY000] [2002] No such file or directory', 'SQLSTATE[HY000] [2002] ソケットが無い（詳細はログ） (Connection: mysql)'];
        yield 'つながらない' => ['mysql', 'SQLSTATE[HY000] [2002] probe-other', 'SQLSTATE[HY000] [2002] 接続できない（詳細はログ） (Connection: mysql)'];
        yield '切れた' => ['mysql', 'SQLSTATE[HY000] [2006] MySQL server has gone away', 'SQLSTATE[HY000] [2006] 接続が切れた（詳細はログ） (Connection: mysql)'];
        yield 'pgsql' => ['pgsql', 'SQLSTATE[08006] [7] connection to server at "db.internal" (10.0.0.1), port 5432 failed: FATAL:  password authentication failed for user "probe-user"', 'SQLSTATE[08006] [7] 接続できない（詳細はログ） (Connection: pgsql)'];
    }

    #[Test]
    #[DataProvider('connectionFailures')]
    public function 接続の失敗は_PDOの文言を使わず固定の言葉にする(string $connection, string $pdoMessage, string $expected): void
    {
        // 接続の失敗では errorInfo が無く、getCode() が番号になる
        $pdo = new PDOException($pdoMessage, 2002);
        $e = new QueryException($connection, 'select 1', [], $pdo, ['driver' => $connection, 'host' => self::VALUES[2], 'port' => 3306, 'database' => self::VALUES[3]]);

        $message = (string) KnownMessage::of($e);

        $this->assertSame($expected, $message);
        $this->assertNoValues($message);
    }

    #[Test]
    public function 許可リストの外の値を含む形は_足した形にも当たらない(): void
    {
        // 値の入る所の無い形だけを足した。名前の所に ' があれば外す
        $e = $this->query('22003', 1264, 'Numeric value out of range', "Out of range value for column 'probe-value' or 'x' at row 1");

        $this->assertSame('SQLSTATE[22003] ドライバー 1264（文言はログ） (Connection: mysql)', KnownMessage::of($e));
    }

    #[Test]
    public function SQLの形を別の枠に出すときは_どの形でもSQLは下の枠と書く(): void
    {
        $allowed = $this->query('22001', 1406, 'String data, right truncated', "Data too long for column 'name' at row 1");
        $other = $this->query('42000', 1142, 'Syntax error or access violation', "SELECT command denied to user 'probe-user'@'10.0.0.1' for table 'secrets'");
        $pdo = new PDOException('SQLSTATE[HY000] [2002] Connection refused', 2002);
        $connection = new QueryException('mysql', 'select 1', [], $pdo, ['driver' => 'mysql']);
        $notPdo = new QueryException('mysql', 'select 1', [], new RuntimeException('probe-secret'));

        $this->assertSame("SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'name' at row 1 (Connection: mysql, SQL: 下の枠)", KnownMessage::of($allowed, true));
        $this->assertSame('SQLSTATE[42000] ドライバー 1142（文言はログ） (Connection: mysql, SQL: 下の枠)', KnownMessage::of($other, true));
        $this->assertSame('SQLSTATE[HY000] [2002] 接続を断られた（詳細はログ） (Connection: mysql, SQL: 下の枠)', KnownMessage::of($connection, true));
        $this->assertSame('（文言はログ） (Connection: mysql, SQL: 下の枠)', KnownMessage::of($notPdo, true));
    }

    #[Test]
    public function previousがPDOExceptionでなければ_文言を使わない(): void
    {
        $e = new QueryException('mysql', 'select 1', [], new RuntimeException('SQLSTATE[HY000] lost connection to probe-user@10.0.0.1'));

        $this->assertSame('SQLSTATE[HY000] （文言はログ） (Connection: mysql)', KnownMessage::of($e));
    }

    #[Test]
    public function HTTPクライアントの失敗は_状態とメソッドとホストと許可した段だけを出す(): void
    {
        $this->assertSame('HTTP 404 POST https://hooks.slack.example/services/{…}/{…}/{…}', KnownMessage::of($this->http(404, 'POST', 'https://hooks.slack.example/services/T0PROBE01/B0PROBE02/ProbeSecretProbeSecret12?x=1')));
        $this->assertSame('HTTP 404 POST https://discord.com/api/webhooks/{…}/{…}', KnownMessage::of($this->http(404, 'POST', 'https://discord.com/api/webhooks/123456789012345678/Probe-Secret_Probe-Secret_Probe-Secret_Probe-Secret_Probe-Secret12')));
        $this->assertSame('HTTP 401 POST https://api.telegram.org/{…}/{…}', KnownMessage::of($this->http(401, 'POST', 'https://api.telegram.org/bot123456:PROBE-probe/sendMessage')));
        $this->assertSame('HTTP 401 GET https://api.example.test/v1/token', KnownMessage::of($this->http(401, 'GET', 'https://api.example.test/v1/token')));
        $this->assertSame('HTTP 500 GET https://api.example.test/v1/users/{…}/messages', KnownMessage::of($this->http(500, 'GET', 'https://user:pass@api.example.test/v1/users/42/messages')));
    }

    #[Test]
    public function URLが取れなければ_状態だけを出す(): void
    {
        $this->assertSame('HTTP 503', KnownMessage::of(new RequestException(new Response(new Psr7Response(503, [], '{"error":"probe-secret"}')))));
    }

    #[Test]
    public function HTTPの接続失敗は_ホストだけを出す(): void
    {
        $guzzle = new ConnectException('cURL error 6: Could not resolve host: probe-user.example.test', new Psr7Request('GET', 'https://api.example.test/v1/users?token=probe-secret'));

        $this->assertSame('接続できない: https://api.example.test', KnownMessage::of(new ConnectionException($guzzle->getMessage(), 0, $guzzle)));
        $this->assertSame('接続できない', KnownMessage::of(new ConnectionException('cURL error 6: probe-user')));
    }

    #[Test]
    public function HTTPの接続の時間切れは_接続できないと言わない(): void
    {
        $guzzle = new \GuzzleHttp\Exception\ConnectTimeoutException('cURL error 28: probe-user', new Psr7Request('GET', 'https://api.example.test/v1/users?token=probe-secret'));

        $this->assertSame('接続の時間切れ: https://api.example.test', KnownMessage::of(new ConnectionException($guzzle->getMessage(), 0, $guzzle)));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function commandLines(): iterable
    {
        yield 'mysqldump -p' => [['mysqldump', '-uroot', '-pS3cretPw', 'hito']];
        yield '--password の後ろ' => [['probe-cli', '--password', 'S3cretPw']];
        yield '引用符の中の -p' => [['probe-cli', "'-pS3cretPw'"]];
        yield 'sshpass -p' => [['sshpass', '-p', 'S3cretPw', 'ssh', 'probe@db.internal']];
        yield '--token' => [['probe-cli', '--token', 'AbCdEf12']];
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('commandLines')]
    public function コマンドの失敗は_コマンドラインを出さず終了コードだけを出す(array $arguments): void
    {
        $process = new \Symfony\Component\Process\Process(['sh', '-c', 'exit 2', '--', ...$arguments]);
        $process->run();

        $laravel = new \Illuminate\Process\Exceptions\ProcessFailedException(new \Illuminate\Process\ProcessResult($process));
        $symfony = new \Symfony\Component\Process\Exception\ProcessFailedException($process);

        foreach ([$laravel, $symfony] as $e) {
            $this->assertSame('外のコマンドの失敗（終了コード 2、コマンドラインはログ）', KnownMessage::of($e));
            $this->assertSame('外のコマンドの失敗・使い方の誤り・終了コード 2', \Ad5\RichPhpChatwork\Details::of($e)->summary);
        }
    }

    #[Test]
    public function コマンドの時間切れと起動の失敗は_コマンドラインを出さない(): void
    {
        $process = new \Symfony\Component\Process\Process(['sh', '-c', 'sleep 2', '--', '-pS3cretPw']);
        $process->setTimeout(0.2);
        try {
            $process->run();
            $this->fail('時間切れにならなかった');
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $timeout) {
        }

        $laravel = new \Illuminate\Process\Exceptions\ProcessTimedOutException($timeout, new \Illuminate\Process\ProcessResult($process));
        foreach ([$timeout, $laravel] as $e) {
            $this->assertSame('外のコマンドの時間切れ（0.2 秒、コマンドラインはログ）', KnownMessage::of($e));
            $this->assertSame('外のコマンドの時間切れ・0.2 秒', \Ad5\RichPhpChatwork\Details::of($e)->summary);
        }

        $start = new \Symfony\Component\Process\Exception\ProcessStartFailedException(new \Symfony\Component\Process\Process(['probe-cli', '-pS3cretPw']), 'probe');
        $this->assertSame('外のコマンドを起動できなかった（コマンドラインはログ）', KnownMessage::of($start));
    }

    #[Test]
    public function 時間切れの秒数は_1秒未満なら小数2桁で_もっと短ければ0_01秒未満と書く(): void
    {
        $this->assertSame('外のコマンドの時間切れ（0.04 秒、コマンドラインはログ）', KnownMessage::of($this->timedOut(0.04)));
        $this->assertSame('外のコマンドの時間切れ（0.01 秒未満、コマンドラインはログ）', KnownMessage::of($this->timedOut(0.001)));
        $this->assertSame('外のコマンドの時間切れ・0.01 秒未満', \Ad5\RichPhpChatwork\Details::of($this->timedOut(0.001))->summary);
    }

    #[Test]
    public function Messengerで動かしたプロセスの失敗は_文脈の終了コードを出す(): void
    {
        $process = new \Symfony\Component\Process\Process(['sh', '-c', 'exit 3', '--', '-pS3cretPw']);
        $process->run();
        $context = new \Symfony\Component\Process\Messenger\RunProcessContext(new \Symfony\Component\Process\Messenger\RunProcessMessage(['sh', '-c', 'exit 3']), $process);
        $e = new \Symfony\Component\Process\Exception\RunProcessFailedException(new \Symfony\Component\Process\Exception\ProcessFailedException($process), $context);

        $this->assertSame('外のコマンドの失敗（終了コード 3、コマンドラインはログ）', KnownMessage::of($e));
    }

    #[Test]
    public function 外のコマンドが強制終了されたら_件名に短い言葉を足し説明を添える(): void
    {
        $process = new \Symfony\Component\Process\Process(['sh', '-c', 'exit 137', '--', '-pS3cretPw']);
        $process->run();
        $kind = \Ad5\RichPhpChatwork\Details::of(new \Symfony\Component\Process\Exception\ProcessFailedException($process));

        $this->assertSame('外のコマンドの失敗・強制終了（SIGKILL）・終了コード 137', $kind->summary);
        $this->assertSame('外から強制終了された（メモリ不足で OS が止めた場合を含む）', $kind->explanation);
    }

    private function timedOut(float $seconds): \Symfony\Component\Process\Exception\ProcessTimedOutException
    {
        $process = new \Symfony\Component\Process\Process(['sh', '-c', 'sleep 2']);
        $process->setTimeout($seconds);
        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
            return $e;
        }

        $this->fail('時間切れにならなかった');
    }

    #[Test]
    public function GoogleのAPIの失敗は_状態だけを出し応答の本文を出さない(): void
    {
        $e = new \Google\Service\Exception('{"error":{"code":404,"message":"Resource Not Found: userKey ' . self::VALUES[4] . '"}}', 404, null, [['reason' => 'notFound']]);

        $this->assertSame('HTTP 404（Google の API。応答の本文はログ）', KnownMessage::of($e));
    }

    #[Test]
    public function 素のGuzzleの応答の失敗は_状態とメソッドとホストを出し応答の本文を出さない(): void
    {
        $request = new Psr7Request('POST', 'https://api.example.test/v1/customers?api_key=' . self::VALUES[4]);
        $response = new Psr7Response(422, [], '{"error":"' . self::VALUES[5] . '"}');
        $e = \GuzzleHttp\Exception\RequestException::create($request, $response);

        $message = KnownMessage::of($e) ?? '';

        $this->assertInstanceOf(\GuzzleHttp\Exception\BadResponseException::class, $e);
        $this->assertStringStartsWith('HTTP 422 POST https://api.example.test', $message);
        $this->assertNoValues($message);
    }

    #[Test]
    public function スケジュールのコマンドの失敗は_名前と終了コードだけを出し引数を出さない(): void
    {
        $e = new \Exception("Scheduled command ['/usr/bin/php' 'artisan' sync:probe --token " . self::VALUES[4] . ' /data/' . self::VALUES[5] . '.csv] failed with exit code [1].');
        $this->assertSame('スケジュールのコマンド sync:probe が終了コード 1 で終わった（引数はログ）', KnownMessage::of($e));

        // 名前の形でない語（. を含む）は名前として出さない
        $unnamed = new \Exception("Scheduled command ['php' 'artisan' '" . self::VALUES[2] . "'] failed with exit code [2].");
        $this->assertSame('スケジュールのコマンドが終了コード 2 で終わった（コマンドラインはログ）', KnownMessage::of($unnamed));
    }

    #[Test]
    public function ほかの例外は組み立てない(): void
    {
        $this->assertNull(KnownMessage::of(new RuntimeException('probe')));
    }

    private function assertNoValues(string $message): void
    {
        foreach (self::VALUES as $value) {
            $this->assertStringNotContainsString($value, $message);
        }
    }

    private function query(string $state, int $driver, string $stateText, string $driverMessage): QueryException
    {
        $pdo = new PDOException("SQLSTATE[{$state}]: {$stateText}: {$driver} {$driverMessage}");
        $pdo->errorInfo = [$state, $driver, $driverMessage];

        return new QueryException('mysql', 'update employees set name = ? where id = ?', [self::VALUES[5], 1], $pdo, ['driver' => 'mysql', 'host' => self::VALUES[2], 'port' => 3306, 'database' => self::VALUES[3]]);
    }

    private function http(int $status, string $method, string $uri): RequestException
    {
        $response = new Response(new Psr7Response($status, [], '{"error":"' . self::VALUES[4] . '"}'));
        $response->transferStats = new TransferStats(new Psr7Request($method, $uri), $response->toPsrResponse());

        return new RequestException($response);
    }
}
