<?php

declare(strict_types=1);

namespace brightdesk\protecteddl\migrations;

use craft\db\Migration;

final class m270102_000000_retire_replaced_links extends Migration
{
    public function safeUp(): bool
    {
        $this->addColumn('{{%bd_downloads}}', 'retired', $this->boolean()->notNull()->defaultValue(false));
        return true;
    }

    public function safeDown(): bool
    {
        // Rolling back would make archived links editable again.
        return false;
    }
}
