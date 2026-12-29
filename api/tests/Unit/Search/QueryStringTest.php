<?php

use MintHCM\Lib\Search\ElasticSearch\ModulePrefixer;
use MintHCM\Lib\Search\ElasticSearch\Operators\QueryString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the query_string clause built for the list search phrase:
 * words become literal prefix terms, analysed the same way as the indexed text.
 */
class QueryStringTest extends TestCase
{
    private function buildClause(string $phrase): array
    {
        $operator = new QueryString(array('value' => $phrase));
        return $operator->getData(new ModulePrefixer('Positions'))['query_string'];
    }

    public function testDateWordIsEscapedAndAnalysedInsteadOfBeingOneRawWildcard(): void
    {
        $clause = $this->buildClause('developer 2026-10-28');

        $this->assertSame('developer* 2026\-10\-28*', $clause['query']);
        $this->assertTrue($clause['analyze_wildcard']);
    }

    public function testClauseKeepsAndOperatorAndBoostedFields(): void
    {
        $clause = $this->buildClause('developer');

        $this->assertSame('AND', $clause['default_operator']);
        $this->assertSame(array('*__last^5', '*__first^4', '*__name.*^3', '*'), $clause['fields']);
    }

    public function testStandaloneDashBetweenWordsIsSkippedInsteadOfExcludingEverything(): void
    {
        $clause = $this->buildClause('2026 - 01 - january');

        $this->assertSame('2026* 01* january*', $clause['query']);
    }

    public function testPhraseOfSeparatorsOnlyIsSearchedLiterally(): void
    {
        $clause = $this->buildClause('-');

        $this->assertSame('\-*', $clause['query']);
    }

    #[DataProvider('reservedCharactersProvider')]
    public function testReservedCharactersAreEscaped(string $phrase, string $expected_query): void
    {
        $this->assertSame($expected_query, $this->buildClause($phrase)['query']);
    }

    public static function reservedCharactersProvider(): array
    {
        return array(
            'slash would start a regex' => array('a/b', 'a\/b*'),
            'unbalanced parenthesis' => array('programista (php', 'programista* \(php*'),
            'colon would select a field' => array('t:1', 't\:1*'),
            'quotes and backslash' => array('x\\y "q"', 'x\\\\y* \"q\"*'),
            'user wildcards are literal' => array('r*?', 'r\*\?*'),
        );
    }

    public function testUnescapableAngleBracketsAreRemoved(): void
    {
        $this->assertSame('ab*', $this->buildClause('a<b> <>')['query']);
    }

    #[DataProvider('phrasesWithoutSearchableTermsProvider')]
    public function testPhraseWithoutSearchableTermsMatchesAllRecords(string $phrase): void
    {
        $operator = new QueryString(array('value' => $phrase));

        $this->assertEquals(
            array('match_all' => new stdClass()),
            $operator->getData(new ModulePrefixer('Positions'))
        );
    }

    public static function phrasesWithoutSearchableTermsProvider(): array
    {
        return array(
            'single space' => array(' '),
            'whitespace only' => array(" \t "),
            'unescapable characters only' => array('<>'),
        );
    }

    public function testWordsAreNotSplitWhereTheAnalyzerKeepsOneToken(): void
    {
        $this->assertSame('jan.kowalski*', $this->buildClause('jan.kowalski')['query']);
    }
}
