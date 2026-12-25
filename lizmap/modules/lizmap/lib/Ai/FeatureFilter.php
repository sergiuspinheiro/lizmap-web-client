<?php

/**
 * Filter of a layer, from the conditions given by the AI assistant.
 *
 * The assistant never writes an expression: it only chooses fields, operators
 * and values, which are checked here before building the expression.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      https://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\Ai;

class FeatureFilter
{
    /** The operators, with the number of values: minimum and maximum */
    public const OPERATORS = array(
        'equals' => array(1, self::MAX_VALUES),
        'not_equals' => array(1, self::MAX_VALUES),
        'contains' => array(1, self::MAX_VALUES),
        'starts_with' => array(1, self::MAX_VALUES),
        'less' => array(1, 1),
        'less_or_equal' => array(1, 1),
        'greater' => array(1, 1),
        'greater_or_equal' => array(1, 1),
        'between' => array(2, 2),
        'is_empty' => array(0, 0),
        'is_not_empty' => array(0, 0),
    );

    /** Maximum number of conditions */
    public const MAX_CONDITIONS = 10;

    /** Maximum number of values of a condition */
    public const MAX_VALUES = 30;

    /** Maximum length of a value */
    public const MAX_VALUE_LENGTH = 200;

    /** SQL operators of the comparisons */
    protected const COMPARISONS = array(
        'less' => '<',
        'less_or_equal' => '<=',
        'greater' => '>',
        'greater_or_equal' => '>=',
    );

    /** @var array<string, array{name: string, alias: string, type: string}> the fields, by name */
    protected $fields = array();

    /** @var array<string, list<string>> the known values of the text fields, by field name */
    protected $values;

    /** @var string the operator to compare texts without the case */
    protected $like;

    /**
     * @param list<array{name: string, alias: string, type: string}> $fields the fields the user can filter; the type
     *                                                                       is number, date, datetime, boolean or text
     * @param array<string, list<string>>                            $values the values of the text fields, by field name
     * @param bool                                                   $ilike  has the data provider the ILIKE operator
     */
    public function __construct(array $fields, array $values = array(), $ilike = false)
    {
        foreach ($fields as $field) {
            $this->fields[$field['name']] = $field;
        }
        $this->values = $values;
        $this->like = $ilike ? 'ILIKE' : 'LIKE';
    }

    /**
     * The type of a field, from the one given by the WFS DescribeFeatureType request.
     *
     * @param string $wfsType the type, e.g. int, decimal, dateTime
     *
     * @return string number, date, datetime, boolean or text
     */
    public static function fieldType($wfsType)
    {
        $type = strtolower(preg_replace('/^.*:/', '', (string) $wfsType));
        if (in_array($type, array('int', 'integer', 'long', 'short', 'decimal', 'double', 'float', 'unsignedint', 'unsignedlong'), true)) {
            return 'number';
        }

        return in_array($type, array('date', 'datetime', 'boolean'), true) ? $type : 'text';
    }

    /**
     * Build the filter from the answer of the assistant.
     *
     * A condition which is not valid is never ignored: the filter would show
     * other features than the ones asked.
     *
     * @param array $data the answer: match (all or any) and conditions
     *
     * @return null|array{expression: string, match: string, conditions: list<array>} the filter, null without condition
     *
     * @throws AssistantException if a condition is not valid
     */
    public function build(array $data)
    {
        $conditions = $data['conditions'] ?? array();
        if (!is_array($conditions)) {
            throw $this->invalid('no list of conditions');
        }
        if (count($conditions) === 0) {
            return null;
        }
        if (count($conditions) > self::MAX_CONDITIONS) {
            throw $this->invalid('too many conditions');
        }
        $match = ($data['match'] ?? 'all');
        if (!in_array($match, array('all', 'any'), true)) {
            throw $this->invalid('unknown match');
        }

        $checked = array();
        $expressions = array();
        foreach ($conditions as $condition) {
            $condition = $this->check($condition);
            $expressions[] = $this->expression($condition);
            $checked[] = array(
                'field' => $condition['field'],
                'label' => $this->fields[$condition['field']]['alias'] ?: $condition['field'],
                'type' => $this->fields[$condition['field']]['type'],
                'operator' => $condition['operator'],
                'values' => $condition['values'],
            );
        }

        return array(
            'expression' => count($expressions) === 1
                ? $expressions[0]
                : '( '.implode($match === 'all' ? ' ) AND ( ' : ' ) OR ( ', $expressions).' )',
            'match' => $match,
            'conditions' => $checked,
        );
    }

    /**
     * Check a condition, and write its values as the ones of the layer.
     *
     * @param mixed $condition the condition given by the assistant
     *
     * @return array{field: string, operator: string, values: list<string>}
     *
     * @throws AssistantException
     */
    protected function check($condition)
    {
        $field = is_array($condition) ? ($condition['field'] ?? null) : null;
        if (!is_string($field) || !array_key_exists($field, $this->fields)) {
            throw $this->invalid('unknown field');
        }
        $operator = $condition['operator'] ?? null;
        if (!is_string($operator) || !array_key_exists($operator, self::OPERATORS)) {
            throw $this->invalid('unknown operator');
        }
        $type = $this->fields[$field]['type'];
        if (in_array($operator, array('contains', 'starts_with'), true) && $type !== 'text') {
            throw $this->invalid('operator '.$operator.' on a field which is not a text');
        }
        if ($type === 'boolean' && (array_key_exists($operator, self::COMPARISONS) || $operator === 'between')) {
            throw $this->invalid('operator '.$operator.' on a boolean field');
        }

        list($min, $max) = self::OPERATORS[$operator];
        $values = array();
        if ($max > 0) {
            foreach (is_array($condition['values'] ?? null) ? $condition['values'] : array() as $value) {
                $value = $this->value($field, $type, $value, in_array($operator, array('equals', 'not_equals'), true));
                if (!in_array($value, $values, true) || $operator === 'between') {
                    $values[] = $value;
                }
            }
        }
        if (count($values) < $min || count($values) > $max) {
            throw $this->invalid('wrong number of values for the operator '.$operator);
        }
        if ($operator === 'between') {
            $type === 'number' ? sort($values, SORT_NUMERIC) : sort($values, SORT_STRING);
        }

        return array('field' => $field, 'operator' => $operator, 'values' => $values);
    }

    /**
     * Check a value.
     *
     * @param string $field the field name
     * @param string $type  the field type
     * @param mixed  $value the value given by the assistant
     * @param bool   $known use the value of the layer written almost the same way
     *
     * @return string the value
     *
     * @throws AssistantException
     */
    protected function value($field, $type, $value, $known)
    {
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        if (!is_scalar($value)) {
            throw $this->invalid('a value is not a text');
        }
        $value = trim((string) $value);
        if ($value === '' || mb_strlen($value) > self::MAX_VALUE_LENGTH || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw $this->invalid('empty, too long or not printable value');
        }

        switch ($type) {
            case 'number':
                $number = str_replace(',', '.', $value);
                if (!preg_match('/^-?\d{1,15}(\.\d{1,10})?$/', $number)) {
                    throw $this->invalid('a value is not a number');
                }

                return $number;

            case 'boolean':
                $boolean = strtolower($value);
                if (!in_array($boolean, array('true', 'false', '1', '0'), true)) {
                    throw $this->invalid('a value is not a boolean');
                }

                return in_array($boolean, array('true', '1'), true) ? 'true' : 'false';

            case 'date':
            case 'datetime':
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}:\d{2})(:\d{2})?)?$/', $value, $parts)
                    || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    throw $this->invalid('a value is not a date');
                }

                // Only the days are compared
                return substr($value, 0, 10);
        }

        if ($known) {
            $same = array_values(array_filter($this->values[$field] ?? array(), static function ($text) use ($value) {
                return self::simplified($text) === self::simplified($value);
            }));
            if (in_array($value, $same, true)) {
                return $value;
            }
            if (count($same) === 1) {
                return $same[0];
            }
        }

        return $value;
    }

    /**
     * A text without its case, accents and repeated spaces.
     *
     * @param string $text the text
     *
     * @return string
     */
    protected static function simplified($text)
    {
        $text = (string) $text;
        if (class_exists('Normalizer')) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_D) ?: $text;
        }

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/\p{Mn}+/u', '', mb_strtolower($text))));
    }

    /**
     * The expression of a condition already checked.
     *
     * @param array{field: string, operator: string, values: list<string>} $condition the condition
     *
     * @return string
     */
    protected function expression(array $condition)
    {
        $name = '"'.str_replace('"', '""', $condition['field']).'"';
        $type = $this->fields[$condition['field']]['type'];
        $values = $condition['values'];

        switch ($condition['operator']) {
            case 'is_empty':
                return $type === 'text' ? $name.' IS NULL OR '.$name." = ''" : $name.' IS NULL';

            case 'is_not_empty':
                return $type === 'text' ? $name.' IS NOT NULL AND '.$name." <> ''" : $name.' IS NOT NULL';

            case 'contains':
                return implode(' OR ', array_map(function ($value) use ($name) {
                    return $name.' '.$this->like.' '.self::pattern($value, '%', '%');
                }, $values));

            case 'starts_with':
                return implode(' OR ', array_map(function ($value) use ($name) {
                    return $name.' '.$this->like.' '.self::pattern($value, '', '%');
                }, $values));

            case 'between':
                return $this->comparison($name, $type, 'greater_or_equal', $values[0])
                    .' AND '.$this->comparison($name, $type, 'less_or_equal', $values[1]);

            case 'equals':
                return $this->equality($name, $type, $condition['field'], $values);

            case 'not_equals':
                // The features without value are not equal either
                return $name.' IS NULL OR NOT ( '.$this->equality($name, $type, $condition['field'], $values).' )';

            default:
                return $this->comparison($name, $type, $condition['operator'], $values[0]);
        }
    }

    /**
     * The expression comparing a field to a value.
     *
     * @param string $name     the enclosed field name
     * @param string $type     the field type
     * @param string $operator the operator, a key of COMPARISONS
     * @param string $value    the value
     *
     * @return string
     */
    protected function comparison($name, $type, $operator, $value)
    {
        if ($type === 'datetime' && in_array($operator, array('greater', 'less_or_equal'), true)) {
            // The whole day: from or until the next one
            $value = self::nextDay($value);
            $operator = $operator === 'greater' ? 'greater_or_equal' : 'less';
        }

        return $name.' '.self::COMPARISONS[$operator].' '.($type === 'number' ? $value : self::literal($value));
    }

    /**
     * The expression of a field having one of the values.
     *
     * @param string       $name   the enclosed field name
     * @param string       $type   the field type
     * @param string       $field  the field name
     * @param list<string> $values the values
     *
     * @return string
     */
    protected function equality($name, $type, $field, array $values)
    {
        if ($type === 'number') {
            return count($values) === 1 ? $name.' = '.$values[0] : $name.' IN ( '.implode(' , ', $values).' )';
        }
        if ($type === 'datetime') {
            return implode(' OR ', array_map(static function ($day) use ($name) {
                return '( '.$name.' >= '.self::literal($day).' AND '.$name.' < '.self::literal(self::nextDay($day)).' )';
            }, $values));
        }

        $exact = array();
        $expressions = array();
        foreach ($values as $value) {
            // Without the case for a value not found in the layer, or which cannot be a literal
            if ($type === 'text' && (!in_array($value, $this->values[$field] ?? array(), true) || strpbrk($value, ';\\') !== false)) {
                $expressions[] = $name.' '.$this->like.' '.self::pattern($value, '', '');
            } else {
                $exact[] = self::literal($value);
            }
        }
        if (count($exact) > 0) {
            array_unshift($expressions, count($exact) === 1 ? $name.' = '.$exact[0] : $name.' IN ( '.implode(' , ', $exact).' )');
        }

        return implode(' OR ', $expressions);
    }

    /**
     * @param string $value the text
     *
     * @return string the text between quotes
     */
    protected static function literal($value)
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    /**
     * The pattern of a LIKE operator. The characters with a meaning for LIKE,
     * for QGIS (\) or for QGIS Server (;) match any character.
     *
     * @param string $value  the text
     * @param string $before put before the text
     * @param string $after  put after the text
     *
     * @return string
     */
    protected static function pattern($value, $before, $after)
    {
        return self::literal($before.str_replace(array('%', '\\', ';'), '_', $value).$after);
    }

    /**
     * @param string $day a day, as 2026-12-31
     *
     * @return string the next day
     */
    protected static function nextDay($day)
    {
        return (new \DateTimeImmutable($day.' 00:00:00', new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
    }

    /**
     * @param string $reason the reason, for the logs
     *
     * @return AssistantException
     */
    protected function invalid($reason)
    {
        return new AssistantException('The filter given by the AI assistant is not valid: '.$reason, 422);
    }
}
