<?php

namespace urgesta\optionsource\controllers;

use Craft;
use craft\web\Controller;
use urgesta\optionsource\services\OptionSource;
use yii\web\Response;

/** Runs a snippet for the settings page preview. Admins only, and only while admin changes are allowed. */
class PreviewController extends Controller
{
    protected array|bool|int $allowAnonymous = false;

    public function actionRun(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();
        $this->requireAdmin(false);

        $twig = (string)$this->request->getRequiredBodyParam('twig');
        $result = (new OptionSource())->preview($twig);

        return $this->asJson([
            'options' => $result['options'],
            'error' => $result['error'],
        ]);
    }
}
