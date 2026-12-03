<?php
/**
 * Standalone regression checks for issue #249.
 *
 * Run with: php tests/regression_issue_249.php
 */

error_reporting(E_ALL);
set_error_handler(static function ($errno, $errstr) {
    throw new ErrorException($errstr, 0, $errno);
}, E_WARNING | E_NOTICE | E_DEPRECATED);

class modX
{
    public $lexicon;
    public $receivedValues = [];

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

        return new class($modx) {
            private $modx;

            public function __construct($modx)
            {
                $this->modx = $modx;
            }

            public function process($properties)
            {
                $this->modx->receivedValues[] = $properties['value'];

                return true;
            }
        };
    }
}

require_once __DIR__ . '/../core/components/formit/src/FormIt.php';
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

function makeValidator(modX $modx, array $config = [])
{
    $formit = new Sterc\FormIt($modx);

    return new Sterc\FormIt\Validator($formit, $config);
}

$validator = makeValidator(new modX());

/* Real calendar dates are accepted and normalized with the strftime-style format. */
check($validator->isDate('d', '2020-02-29') === true, '2020-02-29 is accepted in a leap year');
check($validator->fields['d'] === '02/29/2020', 'default format stores the normalized date');

$validator = makeValidator(new modX());
check($validator->isDate('d', '02/29/2020') === true, 'the default m/d/Y format is accepted');

/* strtotime() normalizes these, but they are not real dates. */
foreach (['2021-02-29', '2021-02-31', '2020-13-01'] as $value) {
    $validator = makeValidator(new modX());
    check($validator->isDate('d', $value) !== true, "{$value} is rejected");
}

/* Existing behaviour that must not change. */
$validator = makeValidator(new modX());
check($validator->isDate('d', '') === true, 'empty values are still allowed');

$validator = makeValidator(new modX());
check($validator->isDate('d', 'tomorrow') === true, 'relative dates are still accepted');

$validator = makeValidator(new modX());
check($validator->isDate('d', '2020-02-29', '%Y-%m-%d') === true, 'custom strftime format is accepted');
check($validator->fields['d'] === '2020-02-29', 'custom strftime format is converted for date()');

/* The trim option must be read from the key the constructor actually defines. */
$modx = new modX();
$validator = makeValidator($modx, ['customValidators' => ['myValidator']]);
$validator->validate('title', '  text  ', 'myValidator');
check($modx->receivedValues === ['text'], 'values are trimmed before validation by default');

$modx = new modX();
$validator = makeValidator($modx, [
    'customValidators' => ['myValidator'],
    'trimValuesBeforeValidation' => false,
]);
$validator->validate('title', '  text  ', 'myValidator');
check($modx->receivedValues === ['  text  '], 'trimValuesBeforeValidation=false disables trimming');

$modx = new modX();
$validator = makeValidator($modx, [
    'customValidators' => ['myValidator'],
    'trim_values_before_validation' => false,
]);
$validator->validate('title', '  text  ', 'myValidator');
check($modx->receivedValues === ['  text  '], 'legacy trim_values_before_validation=false still works');

if ($failures > 0) {
    echo "\n{$failures} check(s) failed.\n";
    exit(1);
}

echo "\nAll checks passed.\n";
