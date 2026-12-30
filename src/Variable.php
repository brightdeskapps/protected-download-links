<?php

declare(strict_types=1);

namespace brightdesk\protecteddl;

use Craft;
use craft\elements\Asset;
use craft\helpers\DateTimeHelper;
use DateTime;

/** craft.protectedDownloads in templates. */
final class Variable
{
    /**
     * A new link for this file. Options: expires ("+2 hours"), max (downloads), user (true for the current visitor), groups (handles).
     */
    public function url(?Asset $asset, array $options = []): string
    {
        if ($asset === null) { // an entry without a file must not break the page
            return '';
        }
        if ($asset->getVolume()->getFs()->hasUrls) {
            Craft::warning('"' . $asset->filename . '" is in a volume with public URLs. Somebody who knows its address can open it without the download link.', Plugin::HANDLE);
        }
        $user = Craft::$app->getUser()->getIdentity();
        $expires = $options['expires'] ?? '+' . Plugin::getInstance()->getSettings()->minutes . ' minutes';
        $date = $expires instanceof DateTime ? $expires : (is_string($expires) ? (date_create($expires) ?: DateTimeHelper::now()) : DateTimeHelper::now());
        random_int(1, 40) === 1 && Links::clean();
        $row = Links::save(null, ['name' => $asset->filename, 'assetId' => $asset->id, 'expires' => $date, 'maxDownloads' => (int)($options['max'] ?? 0) ?: null, 'userId' => ($options['user'] ?? false) ? ($user?->id ?? -1) : null, 'groups' => (array)($options['groups'] ?? []), 'auto' => true]);
        return Links::url($row);
    }

    /** Address of a link made in the control panel, by its id. */
    public function link(int $id): ?string
    {
        $row = Links::get($id);
        return $row ? Links::url($row) : null;
    }
}
