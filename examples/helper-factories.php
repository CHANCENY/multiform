<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use Simp\Multiform\lib\Helper;
use Simp\Multiform\lib\wrapper\FormStateSessionStore;
use Simp\Multiform\lib\wrapper\MultiStepFormWrapper;

if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    throw new RuntimeException('Unable to start the PHP session.');
}

$store = new class implements FormStateSessionStore {
    public function load(string $key): array
    {
        return $_SESSION['multiform'][$key] ?? [];
    }

    public function save(string $key, array $values): void
    {
        $_SESSION['multiform'][$key] = $values;
    }

    public function clear(string $key): void
    {
        unset($_SESSION['multiform'][$key]);
    }
};

$name = Helper::createField([
    'type' => 'text',
    'name' => 'name',
    'label' => 'Your name',
    'required' => true,
    'html_id' => 'hellp',
    'maxlength' => 50,
    'attributes' => [
        'title' => 'my title example',
        'sex' => 50,
    ],
]);

$basicForm = Helper::createForm(
    ['method' => 'post', 'class' => 'contact-form'],
    [
        $name,
        [
            'type' => 'email',
            'name' => 'email',
            'label' => 'Email address',
            'required' => true,
        ],
        [
            'type' => 'submit',
            'value' => 'Send',
        ],
    ]
);

$multiStepForm = Helper::createForm(
    [
        'type' => 'multi-step',
        'store' => $store,
        'styles' => 'plain',
        'method' => 'post',
        'class' => 'contact-wizard',
    ],
    [
        'Your details' => [
            [
                'type' => 'text',
                'name' => 'wizard_name',
                'label' => 'Your name',
                'required' => true,
            ],
        ],
        'Your message' => [
            [
                'type' => 'textarea',
                'name' => 'message',
                'label' => 'Message',
                'required' => true,
            ],
        ],
    ]
);

$flowKey = 'helper-factories-example';
$completedValues = null;
if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && $multiStepForm instanceof MultiStepFormWrapper
    && isset($_POST['_multistep_step'])
) {
    $multiStepForm->processSubmission($flowKey, $_POST);
    if ($multiStepForm->isComplete($flowKey)) {
        $completedValues = $multiStepForm->getValues($flowKey);
        $multiStepForm->clear($flowKey);
    }
}

echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Helper form factories</title><body>';
echo '<h1>Basic form</h1>';
echo $basicForm->create($_POST ?? [], static function ($field): string {
    return Helper::renderField($field, $_POST ?? []);
});

echo '<h1>Multi-step form</h1>';
if ($completedValues !== null) {
    echo '<p>Thank you, ' . Helper::escape($completedValues['wizard_name'] ?? '') . '.</p>';
} elseif ($multiStepForm instanceof MultiStepFormWrapper) {
    echo $multiStepForm->render($flowKey, $multiStepForm->getCurrentStep($flowKey));
}
echo '</body></html>';
