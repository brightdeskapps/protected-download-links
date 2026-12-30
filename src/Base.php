<?php

declare(strict_types=1);

namespace brightdesk\protecteddl;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterUrlRulesEvent;
use craft\web\UrlManager;
use yii\base\Event;

/** Shared by the BrightDesk plugins: control panel routes, settings page and translations. */
abstract class Base extends BasePlugin
{
    public const HANDLE = 'protected-download-links';
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;

    public static function t(string $text, array $params = []): string
    {
        return Craft::t(self::HANDLE, $text, $params);
    }

    /** @return array<string,string> */
    protected function cpRoutes(): array
    {
        return [];
    }

    public function init(): void
    {
        parent::init();
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = __NAMESPACE__ . '\\console';
        }
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function (RegisterUrlRulesEvent $event): void {
            $event->rules = array_merge($event->rules, $this->cpRoutes());
        });
        $this->attach();
    }

    protected function attach(): void
    {
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(CpAsset::class);
        return $view->renderTemplate(self::HANDLE . '/settings', ['settings' => $this->getSettings(), 'plugin' => $this]);
    }
}
