<?php


/**
 *
 * SugarCRM Community Edition is a customer relationship management program developed by
 * SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
 *
 * SuiteCRM is an extension to SugarCRM Community Edition developed by SalesAgility Ltd.
 * Copyright (C) 2011 - 2018 SalesAgility Ltd.
 *
 * MintHCM is a Human Capital Management software based on SuiteCRM developed by MintHCM, 
 * Copyright (C) 2018-2024 MintHCM
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
 * OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * this program; if not, see http://www.gnu.org/licenses or write to the Free
 * Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
 * 02110-1301 USA.
 *
 * You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
 * SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by SugarCRM" 
 * logo and "Supercharged by SuiteCRM" logo and "Reinvented by MintHCM" logo. 
 * If the display of the logos is not reasonably feasible for technical reasons, the 
 * Appropriate Legal Notices must display the words "Powered by SugarCRM" and 
 * "Supercharged by SuiteCRM" and "Reinvented by MintHCM".
 */

namespace MintHCM\Lib\Search\ElasticSearch\Operators;

use MintHCM\Lib\Search\ElasticSearch\ElasticOperator;
use MintHCM\Lib\Search\ElasticSearch\ModulePrefixer;

class QueryString extends ElasticOperator
{
    /** Characters with special meaning in query_string syntax, matched literally after escaping. */
    private const RESERVED_CHARS_PATTERN = '/[+\-=&|!(){}\[\]^"~*?:\\\\\/]/u';

    /** Characters that query_string cannot escape at all, so they are removed. */
    private const UNESCAPABLE_CHARS = array('<', '>');

    /** A word that contains at least one letter or digit, i.e. produces an indexed token. */
    private const CONTENT_WORD_PATTERN = '/[\p{L}\p{N}]/u';

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->value = $this->data ?? '';
    }

    protected function getDataArray(ModulePrefixer $prefixer): array
    {
        $words = preg_split('/\s+/u', trim($this->value), -1, PREG_SPLIT_NO_EMPTY);
        $words = $this->skipSeparatorWords($words);
        $prefix_terms = array();
        foreach ($words as $word) {
            $escaped_word = $this->escapeWord($word);
            if ($escaped_word !== '') {
                $prefix_terms[] = $escaped_word . '*';
            }
        }
        if (empty($prefix_terms)) {
            return $this->getMatchAllClause();
        }
        return array(
            'query_string' => array(
                    "query" => implode(' ', $prefix_terms),
                    "fields" => array("*__last^5", "*__first^4", "*__name.*^3", "*"),
                    "default_operator" => "AND",
                    "analyze_wildcard" => true,
            ),
        );
    }

    /**
     * A phrase without any searchable term (e.g. only whitespace or only "<" and ">") does not
     * narrow the list, so it matches every record instead of building an empty query_string.
     */
    private function getMatchAllClause(): array
    {
        return array('match_all' => new \stdClass());
    }

    /**
     * Drops words without letters or digits (e.g. a standalone "-") when the phrase also has other
     * words: the analyzer indexes no token for them, so with AND they would discard every result.
     * A phrase made only of such words is kept and searched literally.
     */
    private function skipSeparatorWords(array $words): array
    {
        $content_words = preg_grep(self::CONTENT_WORD_PATTERN, $words);
        return empty($content_words) ? $words : array_values($content_words);
    }

    /**
     * Makes a single search word a literal for query_string: reserved characters are escaped,
     * characters that cannot be escaped are removed.
     */
    private function escapeWord(string $word): string
    {
        $word = str_replace(self::UNESCAPABLE_CHARS, '', $word);
        return preg_replace(self::RESERVED_CHARS_PATTERN, '\\\\$0', $word);
    }

    protected function validateData(): bool
    {
        return !empty($this->value);
    }
}
