<?php

use Lizmap\Ai\AssistantException;
use Lizmap\Ai\FeatureFilter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNothing]
class FeatureFilterTest extends TestCase
{
    protected function filter(bool $ilike = true): FeatureFilter
    {
        $fields = array();
        foreach (array('area' => 'number', 'class' => 'text', 'day' => 'date', 'seen' => 'datetime', 'ok' => 'boolean', 'a"b' => 'text') as $name => $type) {
            $fields[] = array('name' => $name, 'alias' => $name === 'area' ? 'Area (ha)' : '', 'type' => $type);
        }

        return new FeatureFilter($fields, array('class' => array('Espaços agrícolas', 'Urbano', 'URBANO', "D'Óbidos", 'a;b')), $ilike);
    }

    #[DataProvider('conditions')]
    public function testCondition(string $field, string $operator, array $values, string $expected): void
    {
        $filter = $this->filter()->build(array('match' => 'all', 'conditions' => array(
            array('field' => $field, 'operator' => $operator, 'values' => $values),
        )));
        $this->assertSame($expected, $filter['expression']);
    }

    public static function conditions(): array
    {
        return array(
            'number' => array('area', 'greater', array('2,5'), '"area" > 2.5'),
            'negative' => array('area', 'less_or_equal', array('-5'), '"area" <= -5'),
            'numbers' => array('area', 'equals', array('1', 2, '1'), '"area" IN ( 1 , 2 )'),
            'sorted' => array('area', 'between', array('10', '9'), '"area" >= 9 AND "area" <= 10'),
            'same bounds' => array('area', 'between', array('9', '9'), '"area" >= 9 AND "area" <= 9'),
            // Written as in the layer, without the case and the accents
            'known text' => array('class', 'equals', array('ESPACOS  agricolas'), '"class" = \'Espaços agrícolas\''),
            'ambiguous text' => array('class', 'equals', array('urbanO'), '"class" ILIKE \'urbanO\''),
            'exact text' => array('class', 'equals', array('Urbano'), '"class" = \'Urbano\''),
            'quote' => array('class', 'equals', array("d'obidos"), '"class" = \'D\'\'Óbidos\''),
            'semicolon' => array('class', 'equals', array('a;b', 'Urbano'), '"class" = \'Urbano\' OR "class" ILIKE \'a_b\''),
            'injection' => array('class', 'equals', array("x' OR '1'='1"), '"class" ILIKE \'x\'\' OR \'\'1\'\'=\'\'1\''),
            'wildcards' => array('class', 'contains', array('50%\\'), '"class" ILIKE \'%50__%\''),
            'starts' => array('class', 'starts_with', array('a', 'b'), '"class" ILIKE \'a%\' OR "class" ILIKE \'b%\''),
            'not' => array('class', 'not_equals', array('Urbano'), '"class" IS NULL OR NOT ( "class" = \'Urbano\' )'),
            'empty' => array('class', 'is_empty', array('ignored'), '"class" IS NULL OR "class" = \'\''),
            'filled number' => array('area', 'is_not_empty', array(), '"area" IS NOT NULL'),
            'date' => array('day', 'greater', array('2025-12-31'), '"day" > \'2025-12-31\''),
            // The whole days
            'datetime after' => array('seen', 'greater', array('2025-12-31'), '"seen" >= \'2026-01-01\''),
            'datetime until' => array('seen', 'between', array('2024-02-01', '2024-02-28T10:00'), '"seen" >= \'2024-02-01\' AND "seen" < \'2024-02-29\''),
            'datetime day' => array('seen', 'equals', array('2025-12-31'), '( "seen" >= \'2025-12-31\' AND "seen" < \'2026-01-01\' )'),
            'boolean' => array('ok', 'equals', array('True'), '"ok" = \'true\''),
            'field name' => array('a"b', 'contains', array('x'), '"a""b" ILIKE \'%x%\''),
        );
    }

    public function testSeveralConditions(): void
    {
        $data = array('match' => 'any', 'conditions' => array(
            array('field' => 'area', 'operator' => 'greater', 'values' => array('2')),
            array('field' => 'class', 'operator' => 'contains', 'values' => array('agr')),
        ));
        $filter = $this->filter(false)->build($data);
        $this->assertSame('( "area" > 2 ) OR ( "class" LIKE \'%agr%\' )', $filter['expression']);
        $this->assertSame('any', $filter['match']);
        $this->assertSame('Area (ha)', $filter['conditions'][0]['label']);
        $this->assertSame('class', $filter['conditions'][1]['label']);

        $data['match'] = 'all';
        $this->assertSame('( "area" > 2 ) AND ( "class" LIKE \'%agr%\' )', $this->filter(false)->build($data)['expression']);

        $this->assertNull($this->filter()->build(array('match' => 'all', 'conditions' => array())));
    }

    #[DataProvider('invalidAnswers')]
    public function testInvalidAnswer(array $data): void
    {
        $this->expectException(AssistantException::class);
        $this->expectExceptionCode(422);
        $this->filter()->build($data);
    }

    public static function invalidAnswers(): array
    {
        $condition = static function ($field, $operator, $values) {
            return array('match' => 'all', 'conditions' => array(array('field' => $field, 'operator' => $operator, 'values' => $values)));
        };

        return array(
            'no list' => array(array('conditions' => 'area > 2')),
            'not a condition' => array(array('conditions' => array('area > 2'))),
            'match' => array(array('match' => 'OR 1=1') + $condition('area', 'less', array('1'))),
            'unknown field' => array($condition('password', 'equals', array('x'))),
            'field as array' => array($condition(array('area'), 'equals', array('1'))),
            'operator' => array($condition('area', '> 1 OR', array('1'))),
            'number' => array($condition('area', 'greater', array('1 OR 1=1'))),
            'exponent' => array($condition('area', 'greater', array('1e99'))),
            'date' => array($condition('day', 'less', array('2025-02-30'))),
            'date expression' => array($condition('day', 'less', array('now()'))),
            'boolean' => array($condition('ok', 'equals', array('maybe'))),
            'boolean order' => array($condition('ok', 'less', array('true'))),
            'text operator on a number' => array($condition('area', 'contains', array('1'))),
            'no value' => array($condition('class', 'equals', array())),
            'empty value' => array($condition('class', 'contains', array(' '))),
            'control character' => array($condition('class', 'contains', array("a\0b"))),
            'long value' => array($condition('class', 'contains', array(str_repeat('a', 201)))),
            'array value' => array($condition('class', 'contains', array(array('a')))),
            'one bound' => array($condition('area', 'between', array('1'))),
            'two values' => array($condition('area', 'less', array('1', '2'))),
            'too many conditions' => array(array('conditions' => array_fill(0, 11, array('field' => 'area', 'operator' => 'is_empty', 'values' => array())))),
        );
    }

    public function testFieldType(): void
    {
        $this->assertSame('number', FeatureFilter::fieldType('int'));
        $this->assertSame('number', FeatureFilter::fieldType('xsd:decimal'));
        $this->assertSame('datetime', FeatureFilter::fieldType('dateTime'));
        $this->assertSame('date', FeatureFilter::fieldType('date'));
        $this->assertSame('boolean', FeatureFilter::fieldType('boolean'));
        $this->assertSame('text', FeatureFilter::fieldType('string'));
        $this->assertSame('text', FeatureFilter::fieldType(''));
    }
}
