<?php

namespace App\Support\Pcr;

use Exception;

/**
 * FormulaEvaluator — v2 with LET support
 *
 * Evaluates formulas that reference form field values using $FIELD['key'] syntax.
 * Supports LET for variables like Excel.
 *
 * Supported field data types:
 *   string    → PHP string (passed through, usable in string functions / IF comparisons)
 *   int       → PHP int
 *   float     → PHP float
 *   text      → PHP string (multiline, same as string for formula purposes)
 *   tuple     → PHP string (the selected option value)
 *   datetime  → PHP string (ISO date string)
 *   field_group → PHP array keyed by sub-field key (use $FIELD['group.sub'] dot notation)
 *   calculated→ already-resolved PHP scalar
 *
 * Formula syntax examples:
 *   $FIELD['quality'] + $FIELD['efficiency']
 *   ROUND(($FIELD['q'] + $FIELD['e'] + $FIELD['t']) / 3, 2)
 *   IF($FIELD['score'] >= 90, 'Excellent', 'Needs Improvement')
 *   CONCAT($FIELD['first_name'], ' ', $FIELD['last_name'])
 *   IF($FIELD['status'] == 'Approved', 1, 0)
 *   AVERAGE($FIELD['rating.quality'], $FIELD['rating.efficiency'])
 *
 *   LET(
 *       quality, $FIELD['quality'],
 *       efficiency, $FIELD['efficiency'],
 *       timeliness, $FIELD['timeliness'],
 *       (quality + efficiency + timeliness) / 3
 *   )
 *
 * Dot-notation for sub-fields:
 *   $FIELD['rating.quality']  →  $fields['rating']['quality']
 *
 * No eval() is used anywhere. A hand-written recursive-descent parser handles
 * all arithmetic, comparisons, and function calls.
 */
class FormulaEvaluator
{
    // ── Supported functions ───────────────────────────────────────────────────
    protected const FUNCTIONS = [
        // Math
        'SUM', 'AVERAGE', 'AVERAGEIF', 'AVERAGEIFS',
        'MIN', 'MAX', 'MEDIAN', 'MODE',
        'ROUND', 'ABS', 'CEIL', 'FLOOR',
        'NPV', 'STDEV.P', 'STDEV.S',
        // Count
        'COUNT', 'COUNTA', 'COUNTBLANK', 'COUNTIF', 'COUNTIFS',
        // Conditional
        'IF', 'IFS', 'AND', 'OR', 'XOR',
        // SumIf
        'SUMIF', 'SUMIFS',
        // String
        'CONCAT', 'LOWER', 'UPPER', 'TRIM', 'LEFT', 'RIGHT', 'LENGTH',
        // Date
        'DATE',
        // Misc
        'RAND',
        // Excel-like LET
        'LET',
    ];

    /** @var array<string, mixed>  flat or nested field values */
    private array $fields = [];

    /** @var array<string, mixed>  pre-evaluated variable values */
    private array $vars = [];

    /** @var array tokenized formula (populated once per evaluate() call) */
    private array $toks = [];

    private int $pos = 0;

    // ─────────────────────────────────────────────────────────────────────────
    // Public API
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Evaluate a formula against a map of field values.
     *
     * @param  string  $formula  The formula string (may reference $VAR['name']).
     * @param  array<string, mixed>  $fields  ['field_key' => value, ...]
     * @param  array  $context  Optional: ['variables' => [['name'=>..,'formula'=>..], ...]]
     *
     * @throws Exception on syntax/runtime errors.
     */
    public static function execute(string $formula, array $fields = [], array $context = []): mixed
    {
        $ev = new self;
        $ev->fields = $fields;

        // Pre-evaluate all variables in order so they can reference each other (earlier ones first)
        foreach ($context['variables'] ?? [] as $varDef) {
            $varName = $varDef['name'] ?? '';
            $varFormula = trim($varDef['formula'] ?? '');
            if ($varName === '' || $varFormula === '') {
                continue;
            }
            $ev->vars[$varName] = $ev->run($varFormula);
        }

        return $ev->run(trim($formula));
    }

    /**
     * Validate a formula without executing it (just checks syntax)
     */
    public static function validate(string $formula, array $dummyFields = []): true|string
    {
        try {
            $ev = new self;
            $ev->fields = $dummyFields;
            $ev->run(trim($formula));

            return true;
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Tokenizer
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Token types:
     *   NUM      numeric literal
     *   STR      string literal 'text' or "text"
     *   BOOL     true / false
     *   NULL     null
     *   FIELD    $FIELD['key'] or $FIELD['parent.child']
     *   IDENT    function name identifier
     *   OP       operator: + - * / ( ) , < > <= >= == != &&  ||
     */
    private function tokenize(string $src): array
    {
        $tokens = [];
        $len = strlen($src);
        $i = 0;

        while ($i < $len) {
            // Skip whitespace
            if (ctype_space($src[$i])) {
                $i++;

                continue;
            }

            // $FIELD['key'] or $FIELD['parent.child']
            if (substr($src, $i, 7) === '$FIELD[') {
                $j = $i + 7;
                // expect ' or "
                if ($j >= $len || ! in_array($src[$j], ["'", '"'])) {
                    throw new Exception("Expected quote after \$FIELD[ at position {$i}");
                }
                $quote = $src[$j++];
                $key = '';
                while ($j < $len && $src[$j] !== $quote) {
                    $key .= $src[$j++];
                }
                if ($j >= $len) {
                    throw new Exception("Unterminated \$FIELD key starting at position {$i}");
                }
                $j++; // closing quote
                if ($j >= $len || $src[$j] !== ']') {
                    throw new Exception("Expected ] after \$FIELD key at position {$j}");
                }
                $j++; // ]
                $tokens[] = ['type' => 'FIELD', 'value' => $key];
                $i = $j;

                continue;
            }

            // $VAR['name']
            if (substr($src, $i, 5) === '$VAR[') {
                $j = $i + 5;
                if ($j >= $len || ! in_array($src[$j], ["'", '"'])) {
                    throw new Exception("Expected quote after \$VAR[ at position {$i}");
                }
                $quote = $src[$j++];
                $name = '';
                while ($j < $len && $src[$j] !== $quote) {
                    $name .= $src[$j++];
                }
                if ($j >= $len) {
                    throw new Exception("Unterminated \$VAR name starting at position {$i}");
                }
                $j++; // closing quote
                if ($j >= $len || $src[$j] !== ']') {
                    throw new Exception("Expected ] after \$VAR name at position {$j}");
                }
                $j++;
                $tokens[] = ['type' => 'VAR', 'value' => $name];
                $i = $j;

                continue;
            }

            // String literal ' or "
            if ($src[$i] === "'" || $src[$i] === '"') {
                $quote = $src[$i++];
                $str = '';
                while ($i < $len && $src[$i] !== $quote) {
                    if ($src[$i] === '\\' && $i + 1 < $len) {
                        $i++;
                        $str .= match ($src[$i]) {
                            'n' => "\n",
                            't' => "\t",
                            '\\' => '\\',
                            default => $src[$i],
                        };
                    } else {
                        $str .= $src[$i];
                    }
                    $i++;
                }
                $i++; // closing quote
                $tokens[] = ['type' => 'STR', 'value' => $str];

                continue;
            }

            // Two-char operators
            $two = substr($src, $i, 2);
            if (in_array($two, ['<=', '>=', '==', '!=', '&&', '||'], true)) {
                $tokens[] = ['type' => 'OP', 'value' => $two];
                $i += 2;

                continue;
            }

            // One-char operators / punctuation
            if (in_array($src[$i], ['+', '-', '*', '/', '<', '>', '(', ')', ','], true)) {
                $tokens[] = ['type' => 'OP', 'value' => $src[$i]];
                $i++;

                continue;
            }

            // Numeric literal (handles negatives only as unary in parser)
            if (ctype_digit($src[$i]) || ($src[$i] === '.' && $i + 1 < $len && ctype_digit($src[$i + 1]))) {
                $j = $i;
                while ($j < $len && (ctype_digit($src[$j]) || $src[$j] === '.')) {
                    $j++;
                }
                $num = substr($src, $i, $j - $i);
                $tokens[] = ['type' => 'NUM', 'value' => str_contains($num, '.') ? (float) $num : (int) $num];
                $i = $j;

                continue;
            }

            // Identifier: function name or keyword (null / true / false)
            if (ctype_alpha($src[$i]) || $src[$i] === '_') {
                $j = $i;
                while ($j < $len && (ctype_alnum($src[$j]) || $src[$j] === '_' || $src[$j] === '.')) {
                    $j++;
                }
                $word = substr($src, $i, $j - $i);
                $lower = strtolower($word);
                if ($lower === 'null') {
                    $tokens[] = ['type' => 'NULL', 'value' => null];
                } elseif ($lower === 'true') {
                    $tokens[] = ['type' => 'BOOL', 'value' => true];
                } elseif ($lower === 'false') {
                    $tokens[] = ['type' => 'BOOL', 'value' => false];
                } else {
                    $tokens[] = ['type' => 'IDENT', 'value' => strtoupper($word)];
                }
                $i = $j;

                continue;
            }

            throw new Exception("Unexpected character '{$src[$i]}' at position {$i} in formula.");
        }

        return $tokens;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Parser entry
    // ─────────────────────────────────────────────────────────────────────────

    private function run(string $formula): mixed
    {
        $this->toks = $this->tokenize($formula);
        $this->pos = 0;

        if (empty($this->toks)) {
            throw new Exception('Empty formula.');
        }

        $result = $this->parseOr();

        if ($this->pos < count($this->toks)) {
            $leftover = $this->toks[$this->pos]['value'];
            throw new Exception("Unexpected token '{$leftover}' at position {$this->pos}.");
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Recursive-descent — precedence (low → high):
    //   OR  →  AND  →  Comparison  →  AddSub  →  MulDiv  →  Unary  →  Primary
    // ─────────────────────────────────────────────────────────────────────────

    private function peek(): ?array
    {
        return $this->toks[$this->pos] ?? null;
    }

    private function consume(): array
    {
        return $this->toks[$this->pos++];
    }

    private function expectOp(string $op): void
    {
        $tok = $this->peek();
        if (! $tok || $tok['type'] !== 'OP' || $tok['value'] !== $op) {
            throw new Exception("Expected '{$op}', got ".($tok ? "'{$tok['value']}'" : 'end of formula').'.');
        }
        $this->pos++;
    }

    private function parseOr(): mixed
    {
        $left = $this->parseAnd();
        while (($tok = $this->peek()) && $tok['type'] === 'OP' && $tok['value'] === '||') {
            $this->pos++;
            $right = $this->parseAnd();
            $left = (bool) $left || (bool) $right;
        }

        return $left;
    }

    private function parseAnd(): mixed
    {
        $left = $this->parseComparison();
        while (($tok = $this->peek()) && $tok['type'] === 'OP' && $tok['value'] === '&&') {
            $this->pos++;
            $right = $this->parseComparison();
            $left = (bool) $left && (bool) $right;
        }

        return $left;
    }

    private function parseComparison(): mixed
    {
        $left = $this->parseAddSub();
        while (($tok = $this->peek()) && $tok['type'] === 'OP'
               && in_array($tok['value'], ['<', '>', '<=', '>=', '==', '!='], true)) {
            $op = $this->consume()['value'];
            $right = $this->parseAddSub();
            $left = $this->compare($left, $op, $right);
        }

        return $left;
    }

    private function parseAddSub(): mixed
    {
        $left = $this->parseMulDiv();
        while (($tok = $this->peek()) && $tok['type'] === 'OP'
               && in_array($tok['value'], ['+', '-'], true)) {
            $op = $this->consume()['value'];
            $right = $this->parseMulDiv();
            if ($op === '+') {
                // Allow string concatenation with +
                $left = (is_string($left) || is_string($right))
                    ? ((string) $left.(string) $right)
                    : ($left + $right);
            } else {
                $left = $left - $right;
            }
        }

        return $left;
    }

    private function parseMulDiv(): mixed
    {
        $left = $this->parseUnary();
        while (($tok = $this->peek()) && $tok['type'] === 'OP'
               && in_array($tok['value'], ['*', '/'], true)) {
            $op = $this->consume()['value'];
            $right = $this->parseUnary();
            if ($op === '/') {
                if ((float) $right == 0.0) {
                    throw new Exception('Division by zero.');
                }
                $left = $left / $right;
            } else {
                $left = $left * $right;
            }
        }

        return $left;
    }

    private function parseUnary(): mixed
    {
        $tok = $this->peek();
        if ($tok && $tok['type'] === 'OP' && $tok['value'] === '-') {
            $this->pos++;

            return -$this->parsePrimary();
        }
        if ($tok && $tok['type'] === 'OP' && $tok['value'] === '+') {
            $this->pos++;

            return $this->parsePrimary();
        }

        return $this->parsePrimary();
    }

    private function parsePrimary(): mixed
    {
        $tok = $this->peek();
        if (! $tok) {
            throw new Exception('Unexpected end of formula.');
        }

        // Grouped sub-expression
        if ($tok['type'] === 'OP' && $tok['value'] === '(') {
            $this->pos++;
            $val = $this->parseOr();
            $this->expectOp(')');

            return $val;
        }

        // Literals
        if (in_array($tok['type'], ['NUM', 'STR', 'BOOL', 'NULL'], true)) {
            $this->pos++;

            return $tok['value'];
        }

        // $FIELD['key'] or $FIELD['parent.child']
        if ($tok['type'] === 'FIELD') {
            $this->pos++;

            return $this->resolveField($tok['value']);
        }

        // $VAR['name']
        if ($tok['type'] === 'VAR') {
            $this->pos++;
            $name = $tok['value'];
            if (! array_key_exists($name, $this->vars)) {
                throw new Exception("\$VAR['{$name}']: variable not defined. Define it in the Variables section.");
            }

            return $this->vars[$name];
        }

        if ($tok['type'] === 'IDENT' && $tok['value'] === 'LET') {
            $this->pos++;
            $this->expectOp('(');
            $savedVars = $this->vars; // snapshot so LET vars are scoped

            $pairs = [];
            while (true) {
                // Peek ahead: if next two tokens are IDENT , then it's a name-value pair
                $nameTok = $this->peek();
                if (! $nameTok || $nameTok['type'] !== 'IDENT') {
                    break;
                }

                // Look ahead one more to see if it's followed by ','
                $afterName = $this->toks[$this->pos + 1] ?? null;
                if (! $afterName || $afterName['type'] !== 'OP' || $afterName['value'] !== ',') {
                    break;
                }

                // Consume name (raw, don't evaluate)
                $name = $this->consume()['value'];
                $this->expectOp(',');
                $value = $this->parseOr(); // evaluate the value expression
                $this->vars[$name] = $value;

                $tok = $this->peek();
                if (! $tok || $tok['type'] !== 'OP' || $tok['value'] !== ',') {
                    break;
                }
                $this->pos++; // consume the comma before the next pair or result
            }

            // Final result expression
            $result = $this->parseOr();
            $this->expectOp(')');
            $this->vars = $savedVars; // restore scope

            return $result;
        }

        // Function call: IDENT(...)
        if ($tok['type'] === 'IDENT') {
            $fn = $tok['value'];
            $this->pos++;

            $next = $this->peek();
            if (! $next || $next['type'] !== 'OP' || $next['value'] !== '(') {
                if (array_key_exists($fn, $this->vars)) {
                    return $this->vars[$fn];
                }
                throw new Exception("Unknown identifier '{$fn}'. Did you mean to use \$FIELD['{$fn}'] or define it with LET?");
            }
            // ─────────────────────────────────────────────────────────────────

            if (! in_array($fn, self::FUNCTIONS, true)) {
                throw new Exception("Unknown function '{$fn}'.");
            }
            $this->expectOp('(');
            $args = $this->parseArgList();
            $this->expectOp(')');

            return $this->callFunction($fn, $args);
        }

        throw new Exception("Unexpected token '{$tok['value']}' (type {$tok['type']}).");
    }

    /** Parse a comma-separated argument list (stops at ')') */
    private function parseArgList(): array
    {
        $args = [];
        // Empty arg list
        $tok = $this->peek();
        if ($tok && $tok['type'] === 'OP' && $tok['value'] === ')') {
            return $args;
        }
        $args[] = $this->parseOr();
        while (($tok = $this->peek()) && $tok['type'] === 'OP' && $tok['value'] === ',') {
            $this->pos++;
            $args[] = $this->parseOr();
        }

        return $args;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Field resolution
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Resolve a field key (possibly dot-notation) to its PHP value.
     *
     * Supports:
     *   'price'           → $this->fields['price']
     *   'rating.quality'  → $this->fields['rating']['quality']
     */
    private function resolveField(string $key): mixed
    {
        // Dot notation for sub-fields
        if (str_contains($key, '.')) {
            $parts = explode('.', $key, 2);
            $parent = $parts[0];
            $child = $parts[1];

            if (! array_key_exists($parent, $this->fields)) {
                throw new Exception("\$FIELD['{$key}']: parent field '{$parent}' not found.");
            }
            $group = $this->fields[$parent];
            if (! is_array($group)) {
                throw new Exception("\$FIELD['{$key}']: '{$parent}' is not a field group.");
            }
            if (! array_key_exists($child, $group)) {
                throw new Exception("\$FIELD['{$key}']: sub-field '{$child}' not found in '{$parent}'.");
            }

            return $this->coerce($group[$child]);
        }

        if (! array_key_exists($key, $this->fields)) {
            throw new Exception("\$FIELD['{$key}']: field not found.");
        }

        return $this->coerce($this->fields[$key]);
    }

    /**
     * Coerce a raw field value to a usable PHP scalar.
     *
     * Data type    | Raw value from DB     | Coerced to
     * -------------|----------------------|---------------------------
     * string/text  | "some text"          | string
     * int          | "42" or 42           | int
     * float        | "3.14" or 3.14       | float
     * tuple        | "Option A"           | string (selected option)
     * datetime     | "2025-06-30T…"       | string (ISO, for comparisons)
     * field_group  | ['key' => val, ...]  | array (access via dot-notation)
     * calculated   | 4.75 (already eval'd)| scalar (returned as-is)
     * null / empty | null or ""            | null
     */
    private function coerce(mixed $value): mixed
    {
        if (is_null($value)) {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_array($value)) {
            return $value;
        }   // field_group — caller handles via dot-notation
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return $value;
        }

        // String — try to preserve numeric type for arithmetic fields
        if (is_string($value)) {
            if ($value === '') {
                return null;
            }
            if (ctype_digit($value)) {
                return (int) $value;
            }
            if (is_numeric($value) && str_contains($value, '.')) {
                return (float) $value;
            }
            if (is_numeric($value)) {
                return (int) $value;
            }

            return $value;  // string, text, tuple, datetime
        }

        return $value;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Comparison helper
    // ─────────────────────────────────────────────────────────────────────────

    private function compare(mixed $left, string $op, mixed $right): bool
    {
        return match ($op) {
            '==' => $left == $right,
            '!=' => $left != $right,
            '<' => $left < $right,
            '>' => $left > $right,
            '<=' => $left <= $right,
            '>=' => $left >= $right,
            default => throw new Exception("Unknown comparison operator '{$op}'."),
        };
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /** Flatten nested arrays into a flat list of scalars (for SUM, AVERAGE, etc.) */
    private function flatten(array $args): array
    {
        $out = [];
        array_walk_recursive($args, function ($v) use (&$out) {
            if (! is_null($v) && ! is_array($v)) {
                $out[] = $v;
            }
        });

        return $out;
    }

    private function numericFlat(array $args): array
    {
        return array_values(array_filter($this->flatten($args), 'is_numeric'));
    }

    private function isTruthy(mixed $v): bool
    {
        if (is_null($v)) {
            return false;
        }
        if (is_bool($v)) {
            return $v;
        }
        if (is_numeric($v)) {
            return (float) $v != 0.0;
        }
        if (is_string($v)) {
            return $v !== '' && strtolower($v) !== 'false';
        }

        return (bool) $v;
    }

    private function matchesCriteria(mixed $value, mixed $criteria): bool
    {
        if (is_string($criteria) && preg_match('/^([<>!=]=?)\s*(.+)$/', $criteria, $m)) {
            $operand = is_numeric(trim($m[2])) ? (float) trim($m[2]) : trim($m[2]);

            return $this->compare($value, $m[1], $operand);
        }

        return $value == $criteria;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Function dispatch
    // ─────────────────────────────────────────────────────────────────────────

    private function callFunction(string $fn, array $args): mixed
    {
        switch ($fn) {

            // ── Math ─────────────────────────────────────────────────────────

            case 'SUM':
                return array_sum($this->numericFlat($args));

            case 'AVERAGE':
                $vals = $this->numericFlat($args);

                return count($vals) ? array_sum($vals) / count($vals) : 0;

            case 'MIN':
                $vals = $this->numericFlat($args);

                return count($vals) ? min($vals) : null;

            case 'MAX':
                $vals = $this->numericFlat($args);

                return count($vals) ? max($vals) : null;

            case 'MEDIAN':
                $vals = $this->numericFlat($args);
                sort($vals);
                $n = count($vals);
                if ($n === 0) {
                    return null;
                }
                $mid = (int) floor(($n - 1) / 2);

                return $n % 2 ? $vals[$mid] : ($vals[$mid] + $vals[$mid + 1]) / 2;

            case 'MODE':
                $vals = $this->numericFlat($args);
                $counts = array_count_values(array_map('strval', $vals));
                arsort($counts);

                return count($counts) ? (float) key($counts) : null;

            case 'ROUND':
                $this->requireArgs($fn, $args, 1);

                return round((float) ($args[0] ?? 0), (int) ($args[1] ?? 0));

            case 'ABS':
                $this->requireArgs($fn, $args, 1);

                return abs((float) $args[0]);

            case 'CEIL':
                $this->requireArgs($fn, $args, 1);

                return (int) ceil((float) $args[0]);

            case 'FLOOR':
                $this->requireArgs($fn, $args, 1);

                return (int) floor((float) $args[0]);

            case 'STDEV.P':
                $vals = array_map('floatval', $this->numericFlat($args));
                $n = count($vals);
                if ($n < 1) {
                    return 0;
                }
                $mean = array_sum($vals) / $n;

                return sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $vals)) / $n);

            case 'STDEV.S':
                $vals = array_map('floatval', $this->numericFlat($args));
                $n = count($vals);
                if ($n < 2) {
                    return 0;
                }
                $mean = array_sum($vals) / $n;

                return sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $vals)) / ($n - 1));

            case 'NPV':
                $this->requireArgs($fn, $args, 2);
                $rate = (float) $args[0];
                $cfs = $this->numericFlat(array_slice($args, 1));
                $npv = 0;
                foreach ($cfs as $t => $cf) {
                    $npv += $cf / (1 + $rate) ** ($t + 1);
                }

                return $npv;

                // ── Count ────────────────────────────────────────────────────────

            case 'COUNT':
                return count(array_filter($this->flatten($args), 'is_numeric'));

            case 'COUNTA':
                return count(array_filter($this->flatten($args), fn ($v) => $v !== null && $v !== ''));

            case 'COUNTBLANK':
                return count(array_filter($this->flatten($args), fn ($v) => $v === null || $v === ''));

            case 'COUNTIF':
                $this->requireArgs($fn, $args, 2);
                $range = $this->flatten([$args[0]]);
                $criteria = $args[1];

                return count(array_filter($range, fn ($v) => $this->matchesCriteria($v, $criteria)));

            case 'COUNTIFS':
                if (count($args) < 2 || count($args) % 2 !== 0) {
                    throw new Exception('COUNTIFS requires an even number of arguments (range, criteria pairs).');
                }
                $pairs = array_chunk($args, 2);
                $ranges = array_map(fn ($p) => $this->flatten([$p[0]]), $pairs);
                $crits = array_column($pairs, 1);
                $n = count($ranges[0]);
                $count = 0;
                for ($i = 0; $i < $n; $i++) {
                    $match = true;
                    foreach ($ranges as $ri => $range) {
                        if (! $this->matchesCriteria($range[$i] ?? null, $crits[$ri])) {
                            $match = false;
                            break;
                        }
                    }
                    if ($match) {
                        $count++;
                    }
                }

                return $count;

                // ── Conditional ──────────────────────────────────────────────────

            case 'IF':
                $this->requireArgs($fn, $args, 2);

                return $this->isTruthy($args[0]) ? $args[1] : ($args[2] ?? null);

            case 'IFS':
                for ($i = 0; $i + 1 < count($args); $i += 2) {
                    if ($this->isTruthy($args[$i])) {
                        return $args[$i + 1];
                    }
                }

                return null;

            case 'AND':
                foreach ($args as $a) {
                    if (! $this->isTruthy($a)) {
                        return false;
                    }
                }

                return true;

            case 'OR':
                foreach ($args as $a) {
                    if ($this->isTruthy($a)) {
                        return true;
                    }
                }

                return false;

            case 'XOR':
                $trues = count(array_filter($args, fn ($a) => $this->isTruthy($a)));

                return $trues === 1;

                // ── SumIf / AverageIf ─────────────────────────────────────────────

            case 'SUMIF':
                $this->requireArgs($fn, $args, 2);
                $range = $this->flatten([$args[0]]);
                $criteria = $args[1];
                $sumRange = isset($args[2]) ? $this->flatten([$args[2]]) : $range;
                $total = 0;
                foreach ($range as $i => $v) {
                    if ($this->matchesCriteria($v, $criteria)) {
                        $total += (float) ($sumRange[$i] ?? 0);
                    }
                }

                return $total;

            case 'SUMIFS':
                $this->requireArgs($fn, $args, 3);
                $sumRange = $this->flatten([$args[0]]);
                $pairs = array_chunk(array_slice($args, 1), 2);
                $ranges = array_map(fn ($p) => $this->flatten([$p[0]]), $pairs);
                $crits = array_column($pairs, 1);
                $total = 0;
                foreach ($sumRange as $i => $v) {
                    $match = true;
                    foreach ($ranges as $ri => $range) {
                        if (! $this->matchesCriteria($range[$i] ?? null, $crits[$ri])) {
                            $match = false;
                            break;
                        }
                    }
                    if ($match) {
                        $total += (float) $v;
                    }
                }

                return $total;

            case 'AVERAGEIF':
                $this->requireArgs($fn, $args, 2);
                $range = $this->flatten([$args[0]]);
                $criteria = $args[1];
                $avgRange = isset($args[2]) ? $this->flatten([$args[2]]) : $range;
                $sum = 0;
                $count = 0;
                foreach ($range as $i => $v) {
                    if ($this->matchesCriteria($v, $criteria)) {
                        $sum += (float) ($avgRange[$i] ?? 0);
                        $count++;
                    }
                }

                return $count > 0 ? $sum / $count : 0;

            case 'AVERAGEIFS':
                $this->requireArgs($fn, $args, 3);
                $avgRange = $this->flatten([$args[0]]);
                $pairs = array_chunk(array_slice($args, 1), 2);
                $ranges = array_map(fn ($p) => $this->flatten([$p[0]]), $pairs);
                $crits = array_column($pairs, 1);
                $sum = 0;
                $count = 0;
                foreach ($avgRange as $i => $v) {
                    $match = true;
                    foreach ($ranges as $ri => $range) {
                        if (! $this->matchesCriteria($range[$i] ?? null, $crits[$ri])) {
                            $match = false;
                            break;
                        }
                    }
                    if ($match) {
                        $sum += (float) $v;
                        $count++;
                    }
                }

                return $count > 0 ? $sum / $count : 0;

                // ── String ───────────────────────────────────────────────────────

            case 'CONCAT':
                return implode('', array_map(fn ($v) => is_null($v) ? '' : (string) $v, $args));

            case 'LOWER':
                $this->requireArgs($fn, $args, 1);

                return strtolower((string) $args[0]);

            case 'UPPER':
                $this->requireArgs($fn, $args, 1);

                return strtoupper((string) $args[0]);

            case 'TRIM':
                $this->requireArgs($fn, $args, 1);

                return trim((string) $args[0]);

            case 'LEFT':
                $this->requireArgs($fn, $args, 2);

                return substr((string) $args[0], 0, (int) $args[1]);

            case 'RIGHT':
                $this->requireArgs($fn, $args, 2);

                return substr((string) $args[0], -(int) $args[1]);

            case 'LENGTH':
                $this->requireArgs($fn, $args, 1);

                return strlen((string) $args[0]);

                // ── Date ─────────────────────────────────────────────────────────

            case 'DATE':
                $this->requireArgs($fn, $args, 3);

                return sprintf('%04d-%02d-%02d', (int) $args[0], (int) $args[1], (int) $args[2]);

                // ── Misc ─────────────────────────────────────────────────────────

            case 'RAND':
                return mt_rand() / mt_getrandmax();

                // ── Excel LET function ───────────────────────────────────────────
            case 'LET':
                // LET(name1, value1, name2, value2, ..., result)
                // Must have odd number of arguments (pairs + final result)
                $argCount = count($args);
                if ($argCount < 3 || $argCount % 2 == 0) {
                    throw new Exception('LET requires an odd number of arguments: name, value pairs and final result');
                }

                // Process each name-value pair
                for ($i = 0; $i < $argCount - 1; $i += 2) {
                    $name = $args[$i];
                    $value = $args[$i + 1];

                    if (! is_string($name)) {
                        throw new Exception('LET variable names must be strings');
                    }

                    // Store in vars array (temporarily)
                    $this->vars[$name] = $value;
                }

                // Return the final expression result
                return $args[$argCount - 1];

            default:
                throw new Exception("Function '{$fn}' is not implemented.");
        }
    }

    private function requireArgs(string $fn, array $args, int $min): void
    {
        if (count($args) < $min) {
            throw new Exception("{$fn} requires at least {$min} argument(s), ".count($args).' given.');
        }
    }
}
