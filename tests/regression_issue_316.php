<?php
/**
 * Standalone regression checks for issue #316 and the follow-up review findings.
 *
 * Run with: php tests/regression_issue_316.php
 */

set_error_handler(static function ($errno, $errstr) {
    throw new ErrorException($errstr, 0, $errno);
}, E_WARNING | E_NOTICE);

class modX
{
    public $lexicon;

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
}

require_once __DIR__ . '/../core/components/formit/src/FormIt.php';
require_once __DIR__ . '/../core/components/formit/src/FormIt/Hook.php';
require_once __DIR__ . '/../core/components/formit/src/FormIt/Request.php';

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

$modx = new modX();

/* A form call without &hooks must not emit "Undefined array key hooks". */
$formit = new Sterc\FormIt($modx);
check($formit->hasHook('recaptcha') === false, 'hasHook() is false when hooks is absent');
check($formit->hasHook('math') === false, 'hasHook("math") is false when hooks is absent');
check($formit->getOption('hooks', 'fallback', 'isset') === '', 'hooks defaults to an empty string');

/* Hooks that are configured must still be detected, including legacy aliases. */
$withHooks = new Sterc\FormIt($modx, ['hooks' => 'recaptcha,math,saveform']);
check($withHooks->hasHook('recaptcha') === true, 'hasHook() detects a configured hook');
check($withHooks->hasHook('FormItSaveForm') === true, 'hasHook() maps legacy hook names');
check($withHooks->hasHook('email') === false, 'hasHook() is false for an unconfigured hook');

/* Manager controller calls these; FormIt::getOption() must exist. */
$branded = new Sterc\FormIt($modx, [
    'branding_url' => 'https://example.com/formit',
    'branding_url_help' => 'https://example.com/help',
]);
check($branded->getBrandingUrl() === 'https://example.com/formit', 'getBrandingUrl() works');
check($branded->getHelpUrl() === 'https://example.com/help?v=5.0.0', 'getHelpUrl() works');
check($branded->getOption('missing', 'default') === 'default', 'getOption() returns the default');

/* Hooks instantiated directly still get a usable placeholder prefix. */
$hook = new Sterc\FormIt\Hook($withHooks);
check($hook->config['placeholderPrefix'] === 'fi.', 'Hook defaults placeholderPrefix to fi.');

/* A missing math challenge in the session must be regenerated, not read as an undefined key. */
$request = new Sterc\FormIt\Request($withHooks);
$hasChallenge = new ReflectionMethod($request, 'hasMathChallengeInSession');
$generateChallenge = new ReflectionMethod($request, 'generateMathChallenge');

unset($_SESSION['formitMath']);
check($hasChallenge->invoke($request) === false, 'missing math session data is detected');

$math = $generateChallenge->invoke($request);
check(is_array($math) && isset($math['op1'], $math['op2'], $math['operator']), 'math challenge is generated');
check($math['op1'] >= $math['op2'], 'math operands produce a positive result');
check(in_array($math['operator'], ['+', '-'], true), 'math operator is valid');
check($hasChallenge->invoke($request) === true, 'generated math challenge is stored in the session');

if ($failures > 0) {
    echo "\n{$failures} check(s) failed.\n";
    exit(1);
}

echo "\nAll checks passed.\n";
