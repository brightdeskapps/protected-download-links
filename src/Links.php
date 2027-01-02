<?php

declare(strict_types=1);

namespace brightdesk\protecteddl;

use Craft;
use craft\db\Query;
use craft\elements\Asset;
use craft\elements\User;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use craft\helpers\UrlHelper;
use DateTime;
use yii\web\ConflictHttpException;

final class Links
{
    public const TABLE = '{{%bd_downloads}}';
    public const LOG = '{{%bd_downloads_log}}';

    /** @return array<string,mixed>|null */
    public static function get(int|string $key): ?array
    {
        $row = (new Query())->from(self::TABLE)->where(is_int($key) ? ['id' => $key] : ['token' => $key])->one();
        return $row ? self::read($row) : null;
    }

    /** @return array<int,array<string,mixed>> links made by hand, newest first */
    public static function all(bool $auto = false, int $limit = 200): array
    {
        return array_map([self::class, 'read'], (new Query())->from(self::TABLE)->where(['auto' => $auto])->orderBy(['id' => SORT_DESC])->limit($limit)->all());
    }

    private static function read(array $row): array
    {
        foreach (['expires', 'lastDownload', 'dateCreated'] as $key) {
            $row[$key] = $row[$key] ? DateTimeHelper::toDateTime($row[$key]) : null;
        }
        $row['groups'] = (array)Json::decodeIfJson((string)$row['groups']) ?: [];
        foreach (['id', 'assetId', 'downloads'] as $key) {
            $row[$key] = (int)$row[$key];
        }
        $row['maxDownloads'] = $row['maxDownloads'] === null ? null : (int)$row['maxDownloads'];
        $row['userId'] = $row['userId'] === null ? null : (int)$row['userId'];
        foreach (['enabled', 'needsLogin', 'auto', 'retired'] as $key) {
            $row[$key] = (bool)($row[$key] ?? false); // 'retired' is missing until the 1.0.1 migration has run
        }
        return $row;
    }

    public static function save(?int $id, array $data): array
    {
        $values = ['name' => mb_substr((string)($data['name'] ?? ''), 0, 250), 'assetId' => (int)$data['assetId'], 'enabled' => (bool)($data['enabled'] ?? true), 'expires' => ($data['expires'] ?? null) ? Db::prepareDateForDb($data['expires']) : null,
            'maxDownloads' => ($data['maxDownloads'] ?? null) ?: null, 'userId' => ($data['userId'] ?? null) ?: null, 'groups' => Json::encode(array_values((array)($data['groups'] ?? []))), 'needsLogin' => (bool)($data['needsLogin'] ?? false), 'auto' => (bool)($data['auto'] ?? false)];
        $db = Craft::$app->getDb();
        return $db->transaction(static function () use ($db, $id, $values): array {
            if ($id !== null) {
                $query = (new Query())->from(self::TABLE)->where(['id' => $id])->createCommand($db);
                $old = $db->createCommand($query->getSql() . ' FOR UPDATE', $query->params)->queryOne();
                if (!$old || $old['retired']) {
                    throw new ConflictHttpException();
                }
                if ((int)$old['assetId'] === $values['assetId']) {
                    Db::update(self::TABLE, $values, ['id' => $id]);
                    return self::get($id);
                }
                Db::update(self::TABLE, ['enabled' => false, 'retired' => true], ['id' => $id]);
            }
            Db::insert(self::TABLE, $values + ['token' => StringHelper::randomString(40)]);
            return self::get((int)$db->getLastInsertID(self::TABLE));
        });
    }

    public static function url(array $row): string
    {
        return UrlHelper::siteUrl(trim(Plugin::getInstance()->getSettings()->path, '/') . '/' . $row['token']);
    }

    /** Reason why the link does not work for this visitor, or null when it does. */
    public static function refusal(array $row, ?User $user): ?string
    {
        if ($row['retired'] || !$row['enabled']) {
            return 'off';
        }
        if ($row['expires'] && $row['expires'] < new DateTime()) {
            return 'expired';
        }
        if ($row['maxDownloads'] !== null && $row['downloads'] >= $row['maxDownloads']) {
            return 'used';
        }
        if (($row['needsLogin'] || $row['userId'] || $row['groups']) && !$user) {
            return 'login';
        }
        if ($row['userId'] && $user->id !== $row['userId'] && !$user->admin) {
            return 'person';
        }
        if ($row['groups'] && !$user->admin && !array_intersect($row['groups'], array_map(static fn($g): string => $g->handle, $user->getGroups()))) {
            return 'person';
        }
        return Asset::find()->site('*')->id($row['assetId'])->exists() ? null : 'missing';
    }

    /** Takes one download in a single database step, so two clicks at once cannot pass the limit. */
    public static function take(array $row): bool
    {
        $where = ['and', ['id' => $row['id']], ['enabled' => true]];
        if ($row['maxDownloads'] !== null) {
            $where[] = ['<', 'downloads', $row['maxDownloads']];
        }
        return Craft::$app->getDb()->createCommand()->update(self::TABLE, ['downloads' => new \yii\db\Expression('[[downloads]] + 1'), 'lastDownload' => Db::prepareDateForDb(new DateTime())], $where)->execute() > 0;
    }

    public static function log(int $id, ?int $userId, string $result): void
    {
        Db::insert(self::LOG, ['linkId' => $id, 'userId' => $userId, 'result' => $result, 'dateCreated' => Db::prepareDateForDb(new DateTime())]);
    }

    /** Links made by templates are removed a week after they expired. */
    public static function clean(): void
    {
        Db::delete(self::TABLE, ['and', ['auto' => true], ['<', 'expires', Db::prepareDateForDb(new DateTime('-7 days'))]]);
    }
}
