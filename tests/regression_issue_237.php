<?php
/**
 * Standalone regression checks for issue #237 and the remaining trim issues.
 *
 * Run with: php tests/regression_issue_237.php
 *
 * The (boolean) casts in Validator's constructor are deprecated on PHP 8.5;
 * they are unrelated to this issue and are fixed separately.
 */

error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(static function ($errno, $errstr) {
    throw new ErrorException($errstr, 0, $errno);
}, E_WARNING | E_NOTICE);

class modX
{
    const LOG_LEVEL_ERROR = 1;
    const LOG_LEVEL_WARN = 2;

    public $lexicon;
    public $logs = [];
    public $processedSnippets = [];

    public function __construct()
    {
        $this->lexicon = new class {
            public function load($lexicon)
            {
                return true;
            }

            public function set($key, $value = null)
            {
                return true;
            }
        };
    }

    public function lexicon($key, $properties = [])
    {
        return $key;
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
        $modx = $this;

        return new class($modx, $criteria) {
            private $modx;
            private $name;

            public function __construct($modx, $criteria)
            {
                $this->modx = $modx;
                $this->name = $criteria['name'] ?? '';
            }

            public function process($properties)
            {
                $this->modx->processedSnippets[] = $this->name;

                return true;
            }
        };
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

function runValidation(modX $modx, array $fields, $validate, $customValidators = [])
{
    $formit = new Sterc\FormIt($modx, ['customValidators' => $customValidators]);
    $validator = new Sterc\FormIt\Validator($formit);
    $dictionary = new Sterc\FormIt\Dictionary($formit);
    $dictionary->fields = $fields;
    $validator->validateFields($dictionary, $validate);

    return $validator;
}

function logsAreEmpty(modX $modx)
{
    return empty($modx->logs);
}

/* The exact example from #237: the last rule ends with a newline, no trailing comma. */
$modx = new modX();
$validator = runValidation($modx, [
    'name' => '',
    'email' => '',
    'message' => '',
    'dsgvo' => '',
], "\n  name:required,\n  email:email:required,\n  message:required,\n  dsgvo:required\n");
check(array_keys($validator->errors) === ['name', 'email', 'message', 'dsgvo'], 'all four multiline rules run, including the last one');
check(logsAreEmpty($modx), 'multiline rules produce no warnings');

/* Whitespace after a colon must not become part of the validator name. */
$modx = new modX();
$validator = runValidation($modx, ['name' => ''], 'name: required');
check(isset($validator->errors['name']), 'a validator with a leading space is still applied');
check(logsAreEmpty($modx), 'a validator with a leading space produces no warning');

$modx = new modX();
$validator = runValidation($modx, ['email' => 'not-an-email'], 'email:email: required');
check(isset($validator->errors['email']), 'a chained validator with a leading space is applied');
check(logsAreEmpty($modx), 'a chained validator with a leading space produces no warning');

/* Whitespace around customValidators entries must not hide the snippet. */
$modx = new modX();
$validator = runValidation($modx, ['title' => 'text'], 'title:myValidator', 'myValidator, otherValidator');
check($modx->processedSnippets === ['myValidator'], 'customValidators entries are trimmed');
check(logsAreEmpty($modx), 'customValidators with spaces produce no warning');

$modx = new modX();
$validator = runValidation($modx, ['title' => 'text'], 'title:myValidator', ['myValidator', ' otherValidator']);
check($modx->processedSnippets === ['myValidator'], 'array customValidators entries are trimmed');
check(logsAreEmpty($modx), 'array customValidators with spaces produce no warning');

/* Whitespace before a =param separator must not break the validator name. */
$modx = new modX();
$validator = runValidation($modx, ['title' => '3'], 'title:range =1-5');
check(logsAreEmpty($modx), 'a validator with a space before =param produces no warning');

/* Empty tokens between separators are ignored. */
$modx = new modX();
$validator = runValidation($modx, ['name' => '', 'email' => ''], 'name:required,,email:email');
check(array_keys($validator->errors) === ['name'], 'empty rules are ignored');
check(logsAreEmpty($modx), 'empty rules produce no warning');

if ($failures > 0) {
    echo "\n{$failures} check(s) failed.\n";
    exit(1);
}

echo "\nAll checks passed.\n";
