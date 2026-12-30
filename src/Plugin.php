<?php

declare(strict_types=1);

namespace brightdesk\protecteddl;

use craft\events\RegisterUrlRulesEvent;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use yii\base\Event;

final class Plugin extends Base
{
    public bool $hasCpSection = true;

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
