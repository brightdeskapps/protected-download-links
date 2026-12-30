<?php

declare(strict_types=1);

namespace brightdesk\protecteddl\migrations;

use craft\db\Migration;

final class Install extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists('{{%bd_downloads}}')) {
            $this->createTable('{{%bd_downloads}}', [
                'id' => $this->primaryKey(),
                'token' => $this->char(40)->notNull(),
                'name' => $this->string(),
                'assetId' => $this->integer()->notNull(),
                'enabled' => $this->boolean()->notNull()->defaultValue(true),
                'expires' => $this->dateTime(),
                'maxDownloads' => $this->integer(),
                'downloads' => $this->integer()->notNull()->defaultValue(0),
                'userId' => $this->integer(),
                'groups' => $this->text(),
                'needsLogin' => $this->boolean()->notNull()->defaultValue(false),
                'auto' => $this->boolean()->notNull()->defaultValue(false),
                'lastDownload' => $this->dateTime(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
        }
        if (!$this->db->tableExists('{{%bd_downloads_log}}')) {
            $this->createTable('{{%bd_downloads_log}}', [
                'id' => $this->primaryKey(),
                'linkId' => $this->integer()->notNull(),
                'userId' => $this->integer(),
                'result' => $this->string(20)->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
            ]);
            $this->createIndex(null, '{{%bd_downloads}}', ['token'], true);
            $this->addForeignKey(null, '{{%bd_downloads}}', ['assetId'], '{{%elements}}', ['id'], 'CASCADE');
            $this->addForeignKey(null, '{{%bd_downloads_log}}', ['linkId'], '{{%bd_downloads}}', ['id'], 'CASCADE');
        }
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%bd_downloads_log}}');
        $this->dropTableIfExists('{{%bd_downloads}}');
        return true;
    }
}
