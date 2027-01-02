<?php

declare(strict_types=1);

namespace brightdesk\protecteddl\controllers;

use brightdesk\protecteddl\Links;
use brightdesk\protecteddl\Plugin;
use Craft;
use craft\elements\Asset;
use craft\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\GoneHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

final class FileController extends Controller
{
    protected array|int|bool $allowAnonymous = ['get'];

    public function actionGet(string $token): Response
    {
        $row = Links::get($token);
        if (!$row) {
            throw new NotFoundHttpException(Plugin::t('This download link does not exist.'));
        }
        $user = Craft::$app->getUser()->getIdentity();
        $why = Links::refusal($row, $user);
        if ($why === 'login') {
            Links::log($row['id'], null, $why);
            if (Craft::$app->getConfig()->getGeneral()->getLoginPath() !== false) {
                return Craft::$app->getUser()->loginRequired();
            }
            // Without a login page Craft would send people to the home page and say nothing.
            throw new ForbiddenHttpException(Plugin::t('Please sign in to download this file.'));
        }
        $asset = $stream = null;
        if ($why === null) {
            // Open the file first: a file that cannot be read must not use up a download.
            $asset = Asset::find()->site('*')->unique()->id($row['assetId'])->one();
            try {
                $stream = $asset->getStream();
            } catch (\Throwable $error) {
                Craft::error($error, Plugin::HANDLE);
                $why = 'missing';
            }
        }
        // HEAD requests do not consume a download. GET previews count like any other GET.
        $request = Craft::$app->getRequest();
        if ($why === null && !$request->getIsHead() && !Links::take($row)) {
            $why = 'used';
        }
        if ($why !== null) {
            Links::log($row['id'], $user?->id, $why);
            $own = trim(Plugin::getInstance()->getSettings()->message);
            $text = $own !== '' ? $own : match ($why) {
                'expired' => Plugin::t('This download link has expired.'),
                'used' => Plugin::t('This download link has been used up.'),
                'person' => Plugin::t('This download is for somebody else.'),
                default => Plugin::t('This download is not available.'),
            };
            throw $why === 'person' ? new ForbiddenHttpException($text) : new GoneHttpException($text);
        }
        if (!$request->getIsHead()) {
            Links::log($row['id'], $user?->id, 'ok');
        }
        // Always the whole file: a request for a part could pass the limit, and streams from cloud volumes cannot jump to a place.
        $request->getHeaders()->remove('Range');
        $response = Craft::$app->getResponse();
        $response->getHeaders()->set('Accept-Ranges', 'none')->set('X-Robots-Tag', 'noindex, nofollow')->set('Cache-Control', 'private, no-store')->set('X-Content-Type-Options', 'nosniff');
        return $response->sendStreamAsFile($stream, $asset->filename, ['fileSize' => $asset->size, 'mimeType' => $asset->getMimeType() ?: 'application/octet-stream']);
    }
}
