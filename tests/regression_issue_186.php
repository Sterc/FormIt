<?php
/**
 * Standalone regression checks for issue #186.
 *
 * Run with: php tests/regression_issue_186.php
 */

set_error_handler(static function ($errno, $errstr) {
    throw new ErrorException($errstr, 0, $errno);
}, E_WARNING | E_NOTICE);

class modX
{
    const LOG_LEVEL_ERROR = 1;
    const LOG_LEVEL_WARN = 2;

    public $lexicon;
    public $logs = [];

    public function __construct()
    {
        $this->lexicon = new class {
            public function load($lexicon)
            {
                return true;
            }
        };
    }

    public function getOption($key, $config = null, $default = null, $skipEmpty = false)
    {
        return $default;
    }

    public function hasPermission($key)
    {
        return true;
    }

    public function getObject($class, $criteria = [])
    {
        return null;
    }

    public function log($level, $message)
    {
        $this->logs[] = ['level' => $level, 'message' => $message];
    }
}

require_once __DIR__ . '/../core/components/formit/src/FormIt.php';
require_once __DIR__ . '/../core/components/formit/src/FormIt/Dictionary.php';
require_once __DIR__ . '/../core/components/formit/src/FormIt/Validator.php';

$failures = 0;

function check($condition, $message)
{
    global $failures;

    if ($condition) {
        echo "ok - {$message}\n";
    } else {
        echo "not ok - {$message}\n";
        $failures++;
    }
}

function runValidation(modX $modx, array $fields, $validate, array $customValidators = [])
{
    $formit = new Sterc\FormIt($modx, [
        'customValidators' => implode(',', $customValidators),
    ]);
    $validator = new Sterc\FormIt\Validator($formit);
    $dictionary = new Sterc\FormIt\Dictionary($formit);
    $dictionary->fields = $fields;
    $validator->validateFields($dictionary, $validate);

    return $validator;
}

function logContains(modX $modx, $needle)
{
    foreach ($modx->logs as $entry) {
        if (strpos($entry['message'], $needle) !== false) {
            return true;
        }
    }

    return false;
}

/* allowSpecialChars disables htmlspecialchars and must not be logged as a missing validator. */
$modx = new modX();
$validator = runValidation($modx, ['title' => 'A & B'], 'title:allowSpecialChars');
check($validator->fields['title'] === 'A & B', 'allowSpecialChars preserves special characters');
check(!logContains($modx, 'allowSpecialChars'), 'allowSpecialChars produces no log message');

/* Adding the flag to customValidators must not trigger "Could not find validator". */
$modx = new modX();
$validator = runValidation($modx, ['title' => 'A & B'], 'title:allowSpecialChars', ['allowSpecialChars']);
check($validator->fields['title'] === 'A & B', 'allowSpecialChars works when listed in customValidators');
check(!logContains($modx, 'Could not find validator'), 'no "Could not find validator" error for the flag');

/* Parameters on the flag must not change the result. */
$modx = new modX();
$validator = runValidation($modx, ['title' => 'A & B'], 'title:allowSpecialChars=1');
check($validator->fields['title'] === 'A & B', 'allowSpecialChars=1 preserves special characters');
check(!logContains($modx, 'allowSpecialChars'), 'allowSpecialChars=1 produces no log message');

/* Together with allowTags the raw HTML is kept, also for legacy field names. */
$modx = new modX();
$validator = runValidation($modx, ['title:allowTags:allowSpecialChars' => '<b>Old</b>'], 'title:allowTags:allowSpecialChars');
check($validator->fields['title'] === '<b>Old</b>', 'legacy field name keeps raw HTML with both flags');
check(!isset($validator->fields['title:allowTags:allowSpecialChars']), 'legacy field name is removed from the field list');
check(!logContains($modx, 'allowSpecialChars'), 'legacy field name produces no log message');

/* Escaping must still happen for fields without the flag. */
$modx = new modX();
$validator = runValidation($modx, ['title' => 'A & B'], 'title');
check($validator->fields['title'] === 'A &amp; B', 'special characters are escaped without allowSpecialChars');

/* Genuinely unknown validators must still be logged (behaviour from #313). */
$modx = new modX();
$validator = runValidation($modx, ['title' => 'text'], 'title:bogusValidator');
check(logContains($modx, 'was skipped because it is not listed in the customValidators property'), 'unknown validators are still logged');

/* A field name starting with a colon is no longer kept in the field list. */
$modx = new modX();
$validator = runValidation($modx, [':odd' => 'x'], '');
check(!isset($validator->fields[':odd']), 'colon-prefixed field name is removed from the field list');

if ($failures > 0) {
    echo "\n{$failures} check(s) failed.\n";
    exit(1);
}

echo "\nAll checks passed.\n";
