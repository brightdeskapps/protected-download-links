<?php

declare(strict_types=1);

namespace brightdesk\protecteddl\controllers;

use brightdesk\protecteddl\CpAsset;
use brightdesk\protecteddl\Links;
use brightdesk\protecteddl\Plugin;
use Craft;
use craft\db\Query;
use craft\elements\Asset;
use craft\elements\User;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

final class CpController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        $this->requirePermission('accessPlugin-' . Plugin::HANDLE);
        $this->getView()->registerAssetBundle(CpAsset::class);
        return true;
    }

    public function actionIndex(): Response
    {
        $auto = (new Query())->from(Links::TABLE)->where(['auto' => true]);
        return $this->renderTemplate(Plugin::HANDLE . '/index', ['rows' => array_map([$this, 'show'], array_values(array_filter(Links::all(), [$this, 'maySee']))), 'autoCount' => $auto->count(), 'autoDownloads' => (int)$auto->sum('[[downloads]]'), 'plugin' => Plugin::getInstance()]);
    }

    /** A link gives out the file, so it is shown only to people who may see that file in Craft. */
    private function maySee(array $row): bool
    {
        $asset = Asset::find()->site('*')->unique()->id($row['assetId'])->one();
        return !$asset || Craft::$app->getElements()->canView($asset);
    }

    private function find(int $id): array
    {
        $row = Links::get($id) ?? throw new NotFoundHttpException();
        return $this->maySee($row) ? $row : throw new ForbiddenHttpException();
    }

    private function show(array $row): array
    {
        $refusal = Links::refusal($row, Craft::$app->getUser()->getIdentity());
        return $row + ['url' => Links::url($row), 'asset' => Asset::find()->site('*')->unique()->id($row['assetId'])->one(), 'why' => $refusal === 'person' ? null : $refusal];
    }

    public function actionEdit(?int $id = null, ?array $row = null, array $errors = []): Response
    {
        if (!$row) {
            $row = $id ? $this->find($id) : ['id' => null, 'name' => '', 'assetId' => null, 'enabled' => true, 'expires' => new \DateTime('+7 days'), 'maxDownloads' => null, 'userId' => null, 'groups' => [], 'needsLogin' => false];
        }
        $asset = $row['assetId'] ? Asset::find()->site('*')->unique()->id($row['assetId'])->one() : null;
        return $this->renderTemplate(Plugin::HANDLE . '/edit', [
            'row' => $row, 'errors' => $errors, 'plugin' => Plugin::getInstance(), 'asset' => $asset, 'person' => $row['userId'] ? User::find()->id($row['userId'])->status(null)->one() : null,
            'url' => ($row['token'] ?? null) ? Links::url($row) : null, 'open' => $asset && $asset->getVolume()->getFs()->hasUrls, 'groups' => array_map(static fn($g): array => ['label' => $g->name, 'value' => $g->handle], Craft::$app->getUserGroups()->getAllGroups()),
            'log' => $row['id'] ? (new Query())->select(['l.*', 'u.username'])->from(['l' => Links::LOG])->leftJoin(['u' => '{{%users}}'], '[[u.id]] = [[l.userId]]')->where(['linkId' => $row['id']])->orderBy(['l.id' => SORT_DESC])->limit(50)->all() : [],
        ]);
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();
        $id = (int)$request->getBodyParam('id') ?: null;
        $id && $this->find($id);
        $post = (array)$request->getBodyParam('row', []);
        $first = static fn($v): ?int => (int)(is_array($v) ? reset($v) : $v) ?: null;
        $data = ['name' => trim((string)$request->getBodyParam('name')), 'enabled' => (bool)$request->getBodyParam('enabled'), 'assetId' => $first($post['assetId'] ?? null), 'expires' => DateTimeHelper::toDateTime($post['expires'] ?? null) ?: null, 'maxDownloads' => max(0, (int)($post['maxDownloads'] ?? 0)) ?: null, 'userId' => $first($post['userId'] ?? null), 'groups' => array_filter((array)($post['groups'] ?? [])), 'needsLogin' => (bool)($post['needsLogin'] ?? false)];
        $errors = [];
        $asset = $data['assetId'] ? Asset::find()->site('*')->unique()->id($data['assetId'])->one() : null;
        if (!$asset || !Craft::$app->getElements()->canView($asset)) {
            $errors['assetId'] = Plugin::t('Choose a file.');
        }
        if ($errors) {
            $this->setFailFlash(Plugin::t('Not saved. Look at the marked fields.'));
            Craft::$app->getUrlManager()->setRouteParams(['row' => $data + ['id' => $id], 'errors' => $errors]);
            return null;
        }
        $data['name'] = $data['name'] ?: $asset->filename;
        $row = Links::save($id, $data);
        $this->setSuccessFlash(Plugin::t('Saved.'));
        return $this->redirect(UrlHelper::cpUrl(Plugin::HANDLE . '/' . $row['id']));
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();
        $row = $this->find((int)Craft::$app->getRequest()->getRequiredBodyParam('id'));
        Db::delete(Links::TABLE, ['id' => $row['id']]);
        $this->setSuccessFlash(Plugin::t('Deleted.'));
        return $this->redirect(UrlHelper::cpUrl(Plugin::HANDLE));
    }
}
