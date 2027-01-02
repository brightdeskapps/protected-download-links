<?php

declare(strict_types=1);

namespace brightdesk\protecteddl;

use brightdesk\protecteddl\migrations\m270102_000000_retire_replaced_links;
use Craft;
use craft\events\RegisterUrlRulesEvent;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use yii\base\Event;

final class Plugin extends Base
{
    public bool $hasCpSection = true;
    public string $schemaVersion = '1.0.1';

    protected function afterInstall(): void
    {
        parent::afterInstall();
        // Craft marks upgrade migrations applied on install. Run this addition on fresh tables too.
        $migration = new m270102_000000_retire_replaced_links(['db' => Craft::$app->getDb()]);
        if (!$migration->up()) {
            throw new \RuntimeException('Could not prepare the download links table.');
        }
    }

    protected function cpRoutes(): array
    {
        $h = self::HANDLE;
        return [$h => "$h/cp/index", "$h/new" => "$h/cp/edit", "$h/<id:\d+>" => "$h/cp/edit"];
    }

    protected function attach(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, function (RegisterUrlRulesEvent $event): void {
            $event->rules[trim($this->getSettings()->path, '/') . '/<token:[A-Za-z0-9]{40}>'] = self::HANDLE . '/file/get';
        });
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, static function (Event $event): void {
            $event->sender->set('protectedDownloads', Variable::class);
        });
    }
}
