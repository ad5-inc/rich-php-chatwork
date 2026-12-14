<?php

declare(strict_types=1);

namespace Ad5\RichPhpChatwork;

/**
 * DB のドライバーの文言（PDO の errorInfo[2]）の許可リスト。当たった形だけを、値を伏せて出す
 *
 * 値は「終わりの語」に向けて最長一致で取るので、値に ' があっても残らない（O'Brien など）。
 * 「なし」の形（列名だけを含む）は引用符の中に ' を許さず、当たらなければ許可リストの外として扱う。
 * 形を足すときは、IN_PLACE（別の例外が写した文言に当てる版）も一緒に足す
 */
final class DriverMessage
{
    /**
     * 形 => 伏せるか。伏せる形は $1（前）$2（値）$3（後ろ）に分ける
     *
     * @var array<string, bool>
     */
    private const SHAPES = [
        "/\\AData too long for column '[^']*' at row \\d+\\z/iu" => false,
        "/\\A(Duplicate entry ')(.*)(' for key '[^']*')\\z/isu" => true,
        "/\\A(Incorrect \\w+ value: ')(.*)(' for column '[^']*'(?: at row \\d+)?)\\z/isu" => true,
        "/\\A(Truncated incorrect \\w+ value: ')(.*)(')\\z/isu" => true,
        "/\\AUnknown column '[^']*' in '[^']*'\\z/iu" => false,
        "/\\A([^']*? near ')(.*)(' at line \\d+)\\z/isu" => true,
        "/\\AColumn '[^']*' cannot be null\\z/iu" => false,
        "/\\AOut of range value for column '[^']*' at row \\d+\\z/iu" => false,
        "/\\AField '[^']*' does(?:n't| not) have a default value\\z/iu" => false,
        '/\ALock wait timeout exceeded; try restarting transaction\z/iu' => false,
        '/\ADeadlock found when trying to get lock; try restarting transaction\z/iu' => false,
        '/\ASubquery returns more than 1 row\z/iu' => false,
        '/\AOperand should contain \d{1,3} column\(s\)\z/iu' => false,
        '/\ALost connection to MySQL server during query\z/iu' => false,
        '/\AQuery execution was interrupted, maximum statement execution time exceeded\z/iu' => false,
    ];

    /** 名前（識別子）だけで書ける物。中に値は入らない */
    private const NAME = '[A-Za-z0-9_$]{1,64}';

    /** 1146 の表が無い。'db.table' の db は {db} にする（設定のデータベース名を出さない） */
    private const TABLE_MISSING = "/\\ATable '(?:([A-Za-z0-9_$]{1,64})\\.)?([A-Za-z0-9_$]{1,64})' does(n't| not) exist\\z/iu";

    /** 1451・1452 の外部キー。括弧の中が名前だけ（`db`.`表`, CONSTRAINT `名前` FOREIGN KEY (`列`) REFERENCES `表` (`列`) と ON 句）のときだけ、db を {db} にして残す */
    private const FOREIGN_KEY = '/\A(Cannot (?:add or update a child|delete or update a parent) row: a foreign key constraint fails \()(.*)(\))\z/isu';

    /** 写された文言の中で、その場で伏せる版（$1・$3 を残し $2 を伏せる） */
    public const IN_PLACE = [
        "/(Duplicate entry ')(.*)(' for key ')/isu",
        "/(Incorrect \\w+ value: ')(.*)(' for column ')/isu",
        "/(Truncated incorrect \\w+ value: ')(.*)(')/isu",
        "/( near ')(.*)(' at line \\d+)/isu",
        '/(a foreign key constraint fails \()(.*)(\))/isu',
    ];

    /**
     * 許可リストに当たれば値を伏せた文言、当たらなければ null
     */
    public static function redact(string $message): ?string
    {
        if (preg_match(self::TABLE_MISSING, $message, $match) === 1) {
            return "Table '" . ($match[1] === '' ? '' : '{db}.') . "{$match[2]}' does{$match[3]} exist";
        }
        if (preg_match(self::FOREIGN_KEY, $message, $match) === 1) {
            return $match[1] . (self::foreignKeyNames($match[2]) ?? Redactor::MARK) . $match[3];
        }

        foreach (self::SHAPES as $pattern => $hasValue) {
            if (preg_match($pattern, $message) !== 1) {
                continue;
            }

            return $hasValue ? Text::replace($pattern, '$1' . Redactor::MARK . '$3', $message) : $message;
        }

        return null;
    }

    /**
     * 外部キーの括弧の中が名前だけの形なら、最初の `db` を {db} にした物。名前の外の文字があれば null（伏せる）
     */
    private static function foreignKeyNames(string $inside): ?string
    {
        $name = '`' . self::NAME . '`';
        $columns = "\\({$name}(?:, {$name}){0,15}\\)";
        $action = '(?: ON (?:DELETE|UPDATE) (?:CASCADE|SET NULL|SET DEFAULT|NO ACTION|RESTRICT)){0,2}';
        $pattern = "/\\A`" . self::NAME . "`(\\.{$name}, CONSTRAINT {$name} FOREIGN KEY {$columns} REFERENCES {$name} {$columns}{$action})\\z/u";

        return preg_match($pattern, $inside, $match) === 1 ? '`{db}`' . $match[1] : null;
    }
}
