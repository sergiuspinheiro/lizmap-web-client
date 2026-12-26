<?php

/**
 * Display the lines of a localized text as the items of a list.
 *
 * {locale_items 'module~file.key'}: each line of the text, separated by \n in the
 * locale file, gives a <li>.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 *
 * @param jTpl   $tpl template engine
 * @param string $key the selector of the text
 */
function jtpl_function_html_locale_items($tpl, $key)
{
    foreach (explode("\n", jLocale::get($key)) as $line) {
        echo '<li>', htmlspecialchars($line), '</li>';
    }
}
