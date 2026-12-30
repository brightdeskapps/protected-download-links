<?php

declare(strict_types=1);

namespace brightdesk\protecteddl;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset as CraftCpAsset;
use craft\web\View;

final class CpAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/assets';
        $this->depends = [CraftCpAsset::class];
        $this->css = ['cp.css'];
        $this->js = [['cp.js', 'type' => 'module']];
        $this->jsOptions = ['position' => View::POS_END];
        parent::init();
    }
}
