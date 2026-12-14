# 伏せる規則と組み立て直す規則

伏せる正規表現は、どんな文字でも来うる文言に対して「これで全部」と言えない。そこでメッセージの作り方を例外の種類で分ける（[0007](decisions/0007-message-by-kind.md)）。

| 種類 | メッセージ |
| --- | --- |
| 形の分かる例外（DB・HTTP クライアント・外のコマンド） | 部品が安全な部品だけで組み立て直す。元の文言は使わない |
| それ以外 | 元の文言を、どんな文言でも省かずに伏せて送る（[0012](decisions/0012-always-send-message.md)） |

伏せた所は固定の「（伏せた）」にする。長さ・頭の文字・ドメインは残さない。

## 文言は省かない

形の分からない例外の文言と notice の行・枠は、どんな形でも省かずに出し、下の規則で値だけを伏せる（[0012](decisions/0012-always-send-message.md)。以前は値の書き出しを含む文言を丸ごと省いていた）。

- 値の書き出し（print_r・var_export・serialize・JSON・http_build_query）も、秘密のキーの値を伏せて出す。serialize の protected・private のプロパティ（名前の前に印が付く）も、長さを偽った値も伏せる
- 複数行の文言は全部の行を出す
- 写したプロセスの文言（`The command "…" failed.`・`The process "…" exceeded the timeout`・`… exceeded the idle timeout`。大文字小文字を区別しない）は、引用符の中のコマンドラインだけを「（伏せた）」にする。コマンドラインに `-p` の後ろのパスワードなどが入るため。`The command "report:dailyy" does not exist.` のような artisan の文言は、この形に当たらないので伏せない

普通の語のキー（`name` など）の値や、キーの無い値（`["…"]`）は伏せない。

## 当てる項目

| 項目 | 当てる規則 | 固定しているテスト |
| --- | --- | --- |
| メッセージ（形の分からない例外） | 全角を揃えてから、写したコマンドラインと、下の規則 1〜10 の全部と鍵の形 | `RedactorTest`・`ReporterTest` |
| メッセージ（形の分かる例外） | 組み立て直す（下の「組み立て直す例外」） | `KnownMessageTest` |
| SQL の形 | 字句の許可リストで組み立てる（下の「SQL の形」） | `SqlShapeTest` |
| notice の地の文の行 | メッセージと同じ | `ReporterTest` |
| notice の枠（`code`） | メッセージと同じ | `RedactorTest`・`ReporterTest` |
| 前後のコード | 規則 2〜5・7、鍵の形、規則 8（値が引用符で始まるときだけ） | `RedactorTest` |
| リクエスト | 規則 6 だけ | `RedactorTest` |
| 件名・種類・説明・Request ID・アプリの行・呼び出しの並び | 当てない（値を含まない作りで守る。説明は決まった文だけ） | `DetailsTest`・`GlossaryTest`・`NamesTest` |

送らない環境（testing・local）でログに書く写しも、伏せた後の本文。サーバーの絶対パス（base path）は相対パスにする（文言・匿名クラス・クロージャの名前の中も）。

## 規則（当てる順）

| 順 | 規則 | 伏せる例 | 伏せない例 |
| --- | --- | --- | --- |
| 1 | 別の例外が写した DB の文言 | 最初の `(Connection: ` から後ろ: `(Connection: mysql, Host: …, SQL: select …)` → `(Connection: mysql, SQL: （ログ）)`。`, SQL: ` が無ければ（途中で切れた）そこから全部 `（伏せた）`。`(Connection: ` が無い（アプリが詰め直した・途中で切れた）ときは全体を「前」として扱う。前は、接続の失敗なら `SQLSTATE[HY000] [1045] 認証に失敗（詳細はログ）` などの固定の言葉、許可リストの形なら値だけ伏せ、どちらでもなければ `SQLSTATE[HY000] [1049] （伏せた）` のように SQLSTATE（`[番号]` があればそこまで）より後ろを伏せる（1044・1049・1130・2003・2005、pgsql の `Key (…)=(…)`・`Failing row contains (…)` など） | SQLSTATE・ドライバーの番号・後ろの `(View: ….php)` の繰り返し（パスの形のときだけ） |
| 1b | 写した HTTP の失敗の応答の本文。Laravel の Http の `HTTP request returned status code N:` と Guzzle の ``resulted in a `…` response:`` から後ろを全部 | `HTTP request returned status code 400: （応答の本文は伏せた）` | その前の文（`同期に失敗: ` など） |
| 2 | JWT（`eyJ….….…`） | `jwt （伏せた）` | — |
| 3 | パスワードのハッシュ（`$2y$…`・`$argon2id$…`） | `hash （伏せた）` | — |
| 4 | `Bearer …`・`Basic …` | `Bearer （伏せた）` | — |
| 5 | URL の利用者情報 | `https://（伏せた）@host.example/x` | `https://host.example/x` |
| 6 | URL・パスの `?` 以降 | `GET /api/x?（伏せた）` | 前後のコードの `'/api/x?page=1'`・ルートのテンプレート `GET /files/{file?}`（リクエストの行のルートには当てない） |
| 7 | メールアドレス（`@` の代わりの `%40` も） | `to （伏せた） failed` | リクエストの中（規則 6 だけ） |
| 7b | 電話番号（`0[1-9]` か `+81` で始まる 10〜11 桁）・クレジットカード（4 桁×4・Amex の 4-6-5・Diners の 4-6-4。12 桁の規則より先）・マイナンバー（12 桁）・`口座`・`account` の後ろ 20 文字までの 7 桁 | `03-1234-5678`・`０３－１２３４－５６７８`・`+81 90-1234-5678`・`(03)1234-5678`・`1234 5678 9012`・`口座番号: 1234567` | SQLSTATE `22001`・HTTP `503`・行番号・`0012345678` のような 0 埋めの番号・UUID の最後の 12 桁・ファイル名の中の数字・前後のコード |
| 8 | キーと値（`Authorization` は方式ごと） | `{"password":（伏せた）}`・`'password' => （伏せた）`・`$secret = （伏せた）`・`XSRF-TOKEN=（伏せた）`・`[password] => （伏せた）`（print_r）・`user[password]=（伏せた）`・`{\"password\":（伏せた）}`（エスケープした JSON）・`Authorization: （伏せた）, rest`・`暗証番号: （伏せた）`・`パスワードは （伏せた） です`・`確認コード「（伏せた）」` | `CSRF token mismatch.`・`The token field is required.`・前後のコードの `$request->password` |
| 8b | URL のパス。スキームのある URL・`\/` でエスケープした URL・ホストの形で始まる URL（`hooks.slack.com/…`）のパスを、段ごとの許可リスト（英小文字の段と `v1` のような段だけ残し、ほかは `{…}`。組み立て直す HTTP の文言と同じ `UrlPath`）に通す。キーと値の後に当てる（先に `{…}` にすると、引用符の無い値が `}` で止まる）。パスは ASCII の文字だけで、`` ` ``、終わりの `.` `,` `:` `;` `!` `]` は含めない（途中の `]` はパスの中、終わりの `]` は `[https://…]` の閉じ括弧として残す）。段は `/` と `\/` のどちらでも区切り、区切りは元の形で残す。スキームの無い URL は `//`・`\/\/` の直後にも当て、ホストの後ろは `/` と `\/` のどちらも受け、ポートを許す（1 つの `/` の後ろは外す）。`lodash.merge/index.js` のようなファイルのパスにも当たるが、伏せすぎる側として受け入れる | `for https://hooks.slack.com/services/{…}/{…}/{…}`・`file_get_contents(https://discord.com/api/webhooks/{…}/{…})`・`https://api.example.com/v1/users/{…}です` | `https://host.example/x`・`` `POST https://api.example.com/v1/charges` ``・`…/v1/users. Retry` |
| 9 | 長い英数字 | 32 文字以上の 16 進・base64 のトークン・`session_{40 文字の 16 進}`・文の終わりが `.` のトークン | 長い snake_case・長いクラス名・UUID・`storage/app/{32 文字}.pdf` |

### 規則の細かい当たり方

- **\u を戻す**: 伏せる前に JSON の `\uXXXX`（サロゲートの組も）を戻す（`json_encode` した「パスワード」のキーに当てるため。本文も戻した形で出る。制御文字・`"`・`\` は戻さない）
- **全角を揃える**: 伏せる前に NFKC で揃える（`０３－…`・`＠`・`：` が半角になり、本文もその形で出る）。intl の `Normalizer` が無い環境では `mb_convert_kana('KVas')` で英数字・記号・空白・半角カナを揃え、`＂` `＇` `＼` も揃える。値の区切りになる全角の `，` `；` `＆` `｝` は揃える前に逃がし、値の中として扱う（`password=hun，ter2` の `ter2` を残さない）
- **規則 7b の境界**: 前後が英数字・`_`・`-` の所は外す。電話番号とマイナンバーの区切りは `-‐−ー－–—/`・空白・`.`・括弧。`+81` の後ろの `(0)` も許す。12 桁の内部 ID など、伏せなくてよい数字も伏せることがある
- **規則 8 のキー**: `password|passwd|pwd|pw(?![a-z])|passphrase|passcode|php[_-]auth[_-]pw|pass(?![a-z])|token|secret|api[_-]?key|private[_-]?key|access[_-]?key|credential|authorization|cookie|session|otp|one[_-]?time|verification[_-]?code|パスワード|暗証番号|トークン|確認番号|確認コード|認証コード|ワンタイム`（大文字小文字を区別しない）
  - 語の前に境界は求めない（`remember_token`・`XSRF-TOKEN` にも当たる）。語の後ろに `[A-Za-z0-9_-]*` が続いてよい（`password_confirmation`）
  - `pass`・`pw` は後ろに英小文字が続かないときだけ（`db_pass`・`smtp_pass`・`pw=` に当て、`passed`・`passenger`・`pwned` に当てない）
  - キーの後ろは `(?:(?:\]|%5D)|(?:\[|%5B)[^\]=&%]*(?:\]|%5D))*\\*['"]?\s*(=>|=|:|：|%3D|%3A)\s*`（print_r と http_build_query の `]`・`%5D`、リストの添字 `password[0]=`・`token[]=`・`tokens%5B0%5D=` の繰り返し、何重にもエスケープした JSON の `\` を許す）。これが無ければ当てない
  - 値が配列（print_r の `Array (`・var_export の `array (`・JSON の `[`・`{`）なら、対応する閉じ括弧まで伏せる（JSON は `"`、var_export は `'` の中の括弧を数えない）
  - serialize の形（`s:8:"password";s:7:"…";`）は、書いてある長さだけ伏せる
  - 日本語のキーに限り、区切りに `は`・`「` も許す。値の終わりは空白か `」`・`。`
  - `Authorization` の値は、方式（Bearer・Token・Digest など）ごと行末か `,` まで
  - 値: 引用符で始まれば、エスケープを考えて閉じる引用符まで（無ければ末尾まで）。引用符が無ければ空白では止めず、行末か `,`・`;`・`&`・`}`・`)` の手前まで（伏せすぎる側を受け入れる）。値は引用符ごと「（伏せた）」にする
  - `session_lifetime: 120` のような伏せなくてよい値も伏せる
- **規則 9 の境界**: 前が英数字・`_`・`\`・`.`・`-` でない所。後ろは英数字・`_`・`-` でなく、`.` なら後ろに英数字が続かない所
  - base64 は `[A-Za-z0-9+_-]{32,}={0,2}` で、英字と数字を両方含み数字が 3 個以上の物だけ
  - UUID の形と、どの区切りも 16 文字未満の snake_case は外す
- **鍵の形**（前後のコード・メッセージ・notice）: `sk_live_…`・`AKIA…`・`AIza…`・`xox[abp]-…`・`gh[pousr]_…`・`-----BEGIN … PRIVATE KEY-----`（その行の末尾まで）
- **失敗したら**: 正規表現が失敗したら（パターンの誤り・バックトラックの上限）、その項目を「（伏せられなかったので省いた。ログを見る）」にする。元の値には戻さない

## 組み立て直す例外

組み立てに失敗したら、メッセージを「（組み立てられなかったので省いた。ログを見る）」にする。元の文言には戻さない。

### QueryException

| 場合 | 文言 |
| --- | --- |
| ドライバーの文言が許可リストに当たる | `SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'name' at row 1 (Connection: mysql, SQL: （ログ）)` |
| 許可リストに当たらない（権限の不足 1142 など） | `SQLSTATE[42000] ドライバー 1142（文言はログ） (Connection: mysql)` |
| 接続の失敗（SQLSTATE `08xxx`、または `HY000` でドライバー 2002・2006・1045。`Details::CONNECTION_FAILURE_DRIVERS`） | `SQLSTATE[HY000] [1045] 認証に失敗（詳細はログ） (Connection: mysql)`。2002 は文言を読んで `名前が引けない`・`接続を断られた`（Connection refused）・`接続の時間切れ`（timed out）・`ソケットが無い`（No such file or directory）を言い分ける（文言は出さない）。2006 は `接続が切れた`、ほかは `接続できない` |
| SQL の形を別の枠に出すとき（上のどの場合も） | 末尾を `(Connection: mysql, SQL: 下の枠)` にする |
| previous が PDOException でない | `SQLSTATE[HY000] （文言はログ） (Connection: mysql)` |

- SQLSTATE とドライバーの番号は、previous の PDOException の `errorInfo` から取る。無ければ文言の頭の `SQLSTATE[…]`・`[番号]` から取る（接続の失敗では `getCode()` が番号になるので使わない）
- Host・Port・Database・SQL・値は出さない。接続名が名前の形でなければ「（伏せた）」
- SQLSTATE の説明（`String data, right truncated` など）は決まった英字のときだけ出す

#### ドライバーの文言の許可リスト

値は「終わりの語」に向けて最長一致で取る（値に `'` があっても残らない）。大文字小文字は区別しない。

| 形 | 伏せる所 |
| --- | --- |
| `Data too long for column '…' at row N` | なし |
| `Duplicate entry '…' for key '…'` | entry の値 |
| `Incorrect \w+ value: '…' for column '…'`（後ろの ` at row N` は有っても無くても） | 値 |
| `Truncated incorrect \w+ value: '…'` | 値 |
| `Unknown column '…' in '…'` | なし |
| `… near '…' at line N`（前に `'` を含まない） | near の後ろ |
| `Cannot add or update a child row: a foreign key constraint fails (…)`（1452）・`Cannot delete or update a parent row: …`（1451） | 括弧の中が名前だけの形（`` `db`.`表`, CONSTRAINT `名前` FOREIGN KEY (`列`) REFERENCES `表` (`列`) `` と ON DELETE・ON UPDATE）なら db を `{db}` にして残す。ほかの文字があれば括弧の中を伏せる |
| `Table '…' doesn't exist`（1146） | なし。`db.表` の db は `{db}` にする（名前の形のときだけ） |
| `Column '…' cannot be null` | なし |
| `Out of range value for column '…' at row N` | なし |
| `Field '…' doesn't have a default value` | なし |
| `Subquery returns more than 1 row`（1242）・`Operand should contain N column(s)`（1241） | なし（固定の文） |
| `Lost connection to MySQL server during query`（2013） | なし（固定の文） |
| `Query execution was interrupted, maximum statement execution time exceeded`（3024） | なし（固定の文） |
| `Lock wait timeout exceeded; try restarting transaction` | なし（固定の文） |
| `Deadlock found when trying to get lock; try restarting transaction` | なし（固定の文） |

「なし」の形は、引用符の中に `'` があれば許可リストの外として扱う。`doesn't` は `does not` でも当てる（アプリが文言を詰め直して `does not` にしていることがある）。

### SQL の形

DB の例外では、値をすべて `?` にした SQL の形を別の `[code]` の枠に出す（[0013](decisions/0013-glossary-and-sql-shape.md)）。

- 元にするのは `QueryException::getSql()`（値を埋める前の SQL）。`getRawSql()`（値を埋めた SQL）と文言は使わない
- 出すのは MySQL・MariaDB の接続だけ。ドライバーは Laravel が例外に添えた接続の詳細（`getConnectionDetails()`）から、無ければ設定 `database.connections.{接続名}.driver` から取る。DB へは問い合わせない。ほかのドライバーは今までどおり `SQL: （ログ）`（PostgreSQL の `$$…$$` のような引用の形を読まないため）

値を埋める前の SQL にも、値が直接入る道がある（Laravel 13 で確かめた物）。

| 道 | 入る物 | 形での扱い |
| --- | --- | --- |
| `whereIntegerInRaw`・Eloquent の `whereKey`（int の主キー）・int のキーの eager load | 整数の並び | 数は `?`。並びは縮める |
| `limit`・`offset`・`groupLimit`・`RAND(seed)` | 整数 | `?` |
| JSON の列（`col->key`） | `'$."key"'` の文字列 | `?` |
| `whereRaw`・`selectRaw`・`orderByRaw`・`havingRaw`・`DB::raw`・`DB::statement`・`DB::unprepared` などに直接書いた SQL | 文字列・数・コメント、引用符なしで埋めた値 | 文字列・数・コメントは `?`。引用符の無い語は許可リストの語だけ残す |
| スキーマの操作（マイグレーション） | 既定値・コメントの文字列 | `?` |
| 識別子に利用者の入力を入れた書き方（`orderBy($request->sort)` など） | バッククォートの中の名前 | 名前の文字だけなら残る（下の「伏せきれない物」） |
| データベース名を付けた表（`other_db.users`） | データベースの名前 | 接続の設定と同じ名前は `{db}` にする |

左から 1 文字ずつ読み（正規表現の後戻りを使わない）、次の字句だけを残す。

| 字句 | 出す物 |
| --- | --- |
| バッククォートの識別子で、中身が `[A-Za-z0-9_$]{1,64}` | そのまま。接続の設定のデータベース名と同じなら `{db}`。中身が違えば `?` |
| 引用符の無い語のうち、許可リストの語（SQL のキーワードとよく使う関数・型。大文字小文字を区別しない） | 小文字にして出す |
| `?` | そのまま |
| 記号 `( ) , . = < > ! * + - / % \|` と空白 | そのまま（空白は 1 つにまとめる） |
| `'…'`・`"…"`（`\` の後ろの 1 文字と、重ねた引用符は中身として読む） | `?`。閉じが無ければ末尾まで `?` |
| 数（数字で始まる語。`0x1f`・`1e-5`・`1.5` を含む） | `?` |
| コメント（`--`・`#` から行末、`/* … */`。閉じが無ければ末尾まで） | `?` |
| 許可リストに無い語・そのほかの文字（`@`・`:`・`;`・`[`・`{`・全角など） | `?`（`?` にした物が空白を挟んで続けば 1 つ） |

- 文字列の中の `\` を常に逃がしとして読む。`NO_BACKSLASH_ESCAPES` の DB では文字列を長く読みすぎるが、`?` に飲む側（伏せすぎる側）なので受け入れる
- 引用符の無い語を許可リストにするのは、`whereRaw("token = {$token}")` のように埋めた値を残さないため。Laravel は MySQL では識別子をいつもバッククォートで包むので、ふつうの問い合わせでは表名・列名を失わない。raw で引用符なしに書いた列名は `?` になる（`deleted_at is null` は `? is null`）
- 出す文字に `[` `]`・引用符・改行が入らず、`{` `}` は `{db}` だけ。`[/code]`・`[To:…]`・`[info]` は字句の段階で作れない。そのうえで `Text::field()`（[code] の中の逃がし）にも通す

並びを縮める（字句の並びに対して行う）。

| 形 | 縮めた形 |
| --- | --- |
| 括弧の中が `?` と `,` だけで、`?` が 4 個以上 | `(? ×120)` |
| `values` の後ろで、同じ形の括弧が `,` で 2 つ以上続く | `values (?, ?, ?) ×500` |
| 3 個以下、または `values` の後ろの 1 行（列と対になる） | 縮めない |

- 読む SQL は先頭の 20,000 バイトまで。後ろは読まず、形の末尾に `…` を付ける（途中の文字列が閉じていなくても末尾まで `?`）
- 出す形は表示幅 600 まで。超えたら末尾を `…（長いので省いた。全文はログ）` にする
- 組み立てに失敗したら（読み取りの例外など）、形の行と枠を出さず、メッセージは今までどおり `SQL: （ログ）` にする

### RequestException

`HTTP {状態コード}` に、URL が取れたときだけ ` {メソッド} {スキーム}://{ホスト}{パス}` を足す。

- URL は `$e->response->effectiveUri()`（transferStats から）。メソッドは transferStats のリクエストから
- 利用者情報・ポート・`?` 以降は出さない。応答の本文は出さない
- パスは段ごとの許可リスト。`^[a-z][a-z_-]{0,30}$` と `^v\d{1,2}$` の段だけ残し、ほかは `{…}`

| URL | パス |
| --- | --- |
| Slack の Webhook | `/services/{…}/{…}/{…}` |
| Discord の Webhook | `/api/webhooks/{…}/{…}` |
| Telegram | `/{…}/{…}`（`sendMessage` は大文字を含むので残らない。大文字を許すと英字だけの秘密の段が残りうる） |
| `/v1/users/42/messages` | `/v1/users/{…}/messages` |
| `/v1/token` | `/v1/token` |

### Google の API・素の Guzzle

| 例外 | 文言 |
| --- | --- |
| `Google\Service\Exception` | `HTTP 404（Google の API。応答の本文はログ）`。URL は例外に無いので出さない。reason は件名と種類の行に出る |
| `GuzzleHttp\Exception\BadResponseException`（`ClientException`・`ServerException`） | `HTTP 422 POST https://api.example.com/v1/{…}`。RequestException と同じく、パスは段ごとの許可リスト |

どちらも文言（応答の本文の JSON）は読まない。google/apiclient・guzzle が入っていない環境では当たらない。

### 主の文言に写された原因の文言

アプリが `"同期に失敗: {$e->getMessage()}"` と原因の文言を詰めて投げ直すと、応答の本文が主の文言に入る。原因（previous）が上の組み立て直す例外なら、主の文言の中のその文言（全文、無ければ頭の 40 文字から後ろ）を、原因の組み立て直した文言に置き換えてから伏せる（`同期に失敗: HTTP 404（Google の API。応答の本文はログ）`）。原因の文言が 10 文字未満なら探さない。

原因を previous に渡さずに文言だけを詰めた物は見分けられない（規則 1b に当たる形でなければ、ほかの規則だけが当たる）。

### スケジュールのコマンドの失敗

`schedule:run` が投げる素の `Exception`（`Scheduled command [...] failed with exit code [N].`）。コマンドラインは引数（`--token` の値・ファイルのパスなど）を含むので使わない。

| 場合 | 文言 |
| --- | --- |
| artisan の次の語が名前の形（英数字と `_` `:` `-`） | `スケジュールのコマンド report:daily が終了コード 1 で終わった（引数はログ）` |
| 名前が取れない | `スケジュールのコマンドが終了コード 2 で終わった（コマンドラインはログ）` |

### 原因の行

原因（previous）の行には、クラス・場所と、Details の要約（HTTP の状態・Google の reason・SQLSTATE など決まった値）だけを出す。原因が上の組み立て直す例外なら「原因の文言: 」の 1 行を足す（主の文言に同じ物が入っていれば重ねない）。形の分からない原因の文言は出さない。

### プロセスの例外

Laravel の `Process`（`ProcessFailedException`・`ProcessTimedOutException`）と Symfony の Process（`ProcessFailedException`・`ProcessTimedOutException`・`ProcessStartFailedException`・`RunProcessFailedException`）。文言はコマンドライン（`-p` の後ろのパスワード・`--token` の値など）を含むので使わない。

| 場合 | 文言 | 件名の要約 |
| --- | --- | --- |
| 失敗 | `外のコマンドの失敗（終了コード 2、コマンドラインはログ）` | `外のコマンドの失敗・終了コード 2` |
| 失敗（終了コードが取れない） | `外のコマンドの失敗（コマンドラインはログ）` | `外のコマンドの失敗` |
| 時間切れ | `外のコマンドの時間切れ（60 秒、コマンドラインはログ）` | `外のコマンドの時間切れ・60 秒` |
| 起動できなかった | `外のコマンドを起動できなかった（コマンドラインはログ）` | `外のコマンドを起動できなかった` |

- 「外のコマンド」と書くのは、artisan の「コマンド: …」の入口の行と取り違えないため
- 終了コードは Laravel は `$e->result->exitCode()`、Symfony は `$e->getProcess()->getExitCode()`、Messenger で動かした `RunProcessFailedException` は `$e->context->exitCode`
- 秒数は Symfony の時間切れの例外の `getExceededTimeout()`。1 秒以上は小数 1 桁まで、1 秒未満は小数 2 桁まで（`0.04 秒`）、0.005 秒未満は「0.01 秒未満」

### ConnectionException

`接続できない: {スキーム}://{ホスト}`。ホストは previous（Guzzle の例外）の `getRequest()->getUri()` から取る。取れなければ `接続できない` だけ。ConnectionException の文言は読まない。

## 伏せきれない物

- 氏名・住所のような形の無い個人情報と、普通の語のキーの値。送り先の部屋には、文言を見てよい人だけを入れる
- SQL の形の中の名前。識別子に利用者の入力を入れた書き方（`orderBy($request->sort)` で名前の文字だけの値）、接続の設定と違うデータベースの名前、テナントごとの表名（`tenant_123_x`）。値ではなく名前として出る。同じ値は 1054 の許可リスト（`Unknown column '…'`）でも今までどおり出る
- 形の決まっていない秘密（短いパスワードをキーの無い文に入れたなど）
- 規則 9 に当たらない短いトークン（32 文字未満）

使う側は、`notice()` の行・Context の値・利用者の関数に値を入れないことで守る（[README](../README.md#入れてよい値使う側が渡す物)）。
