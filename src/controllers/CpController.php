<?php

declare(strict_types=1);

namespace brightdesk\protecteddl\controllers;

use brightdesk\protecteddl\CpAsset;
use brightdesk\protecteddl\Links;
use brightdesk\protecteddl\Plugin;
use Craft;
use craft\db\Query;
use craft\elements\Asset;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use yii\web\ConflictHttpException;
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
        $auto = Craft::$app->getUser()->getIsAdmin() ? (new Query())->from(Links::TABLE)->where(['auto' => true]) : null;
        return $this->renderTemplate(Plugin::HANDLE . '/index', ['rows' => array_map([$this, 'show'], array_values(array_filter(Links::all(), [$this, 'maySee']))), 'autoCount' => $auto?->count(), 'autoDownloads' => (int)$auto?->sum('[[downloads]]'), 'plugin' => Plugin::getInstance()]);
    }

    /** A link gives out the file, so it is shown only to people who may see that file in Craft. */
    private function maySee(array $row): bool
    {
        $asset = Asset::find()->site('*')->unique()->id($row['assetId'])->one();
        return $asset !== null && Craft::$app->getElements()->canView($asset);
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

    public function actionEdit(?int $id = null): Response
    {
        $row = $id ? $this->find($id) : ['id' => null, 'name' => '', 'assetId' => null, 'enabled' => true, 'expires' => new \DateTime('+7 days'), 'maxDownloads' => null, 'userId' => null, 'groups' => [], 'needsLogin' => false];
        return $this->renderEdit($row, $row);
    }

    private function renderEdit(array $row, array $saved, array $errors = []): Response
    {
        $elements = Craft::$app->getElements();
        $user = Craft::$app->getUser()->getIdentity();
        $showPeople = $user->can('viewUsers');
        $asset = $row['assetId'] ? Asset::find()->site('*')->unique()->id($row['assetId'])->one() : null;
        $asset = $asset && $elements->canView($asset, $user) ? $asset : null;
        $person = $showPeople && $row['userId'] ? Craft::$app->getUsers()->getUserById($row['userId']) : null;
        $log = $saved['id'] ? (new Query())->from(Links::LOG)->where(['linkId' => $saved['id']])->orderBy(['id' => SORT_DESC])->limit(50)->all() : [];
        $names = [];
        foreach ($log as &$item) {
            $id = (int)$item['userId'];
            if (!array_key_exists($id, $names)) {
                $visitor = $id ? Craft::$app->getUsers()->getUserById($id) : null;
                $names[$id] = $visitor && $elements->canView($visitor, $user) ? $visitor->username : null;
            }
            $item['username'] = $names[$id];
        }
        unset($item);
        return $this->renderTemplate(Plugin::HANDLE . '/edit', [
            'row' => $row, 'errors' => $errors, 'plugin' => Plugin::getInstance(), 'asset' => $asset,
            'person' => $person && $elements->canView($person, $user) ? $person : null,
            'url' => isset($saved['token']) && empty($saved['retired']) ? Links::url($saved) : null,
            'open' => $asset && $asset->getVolume()->getFs()->hasUrls,
            'showPeople' => $showPeople,
            'groups' => $showPeople ? array_map(static fn($g): array => ['label' => $g->name, 'value' => $g->handle], Craft::$app->getUserGroups()->getAllGroups()) : [],
            'log' => $log,
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();
        $id = (int)$request->getBodyParam('id') ?: null;
        $saved = $id ? $this->find($id) : ['id' => null];
        if (!empty($saved['retired'])) {
            throw new ConflictHttpException();
        }
        $post = (array)$request->getBodyParam('row', []);
        $first = static fn($v): ?int => (int)(is_array($v) ? reset($v) : $v) ?: null;
        $data = ['name' => trim((string)$request->getBodyParam('name')), 'enabled' => (bool)$request->getBodyParam('enabled'), 'assetId' => $first($post['assetId'] ?? null), 'expires' => DateTimeHelper::toDateTime($post['expires'] ?? null) ?: null, 'maxDownloads' => max(0, (int)($post['maxDownloads'] ?? 0)) ?: null, 'userId' => $first($post['userId'] ?? null), 'groups' => array_filter((array)($post['groups'] ?? [])), 'needsLogin' => (bool)($post['needsLogin'] ?? false)];
        $errors = [];
        $asset = $data['assetId'] ? Asset::find()->site('*')->unique()->id($data['assetId'])->one() : null;
        if (!$asset || !Craft::$app->getElements()->canView($asset)) {
            $errors['assetId'] = Plugin::t('Choose a file.');
        }
        $user = Craft::$app->getUser()->getIdentity();
        if (!$user->can('viewUsers')) {
            $data['userId'] = $saved['userId'] ?? null;
            $data['groups'] = $saved['groups'] ?? [];
        } elseif ($data['userId'] && $data['userId'] !== ($saved['userId'] ?? null)) {
            $person = Craft::$app->getUsers()->getUserById($data['userId']);
            if (!$person || !Craft::$app->getElements()->canView($person, $user)) {
                throw new ForbiddenHttpException();
            }
        }
        if ($errors) {
            $this->setFailFlash(Plugin::t('Not saved. Look at the marked fields.'));
            return $this->renderEdit($data + ['id' => $id], $saved, $errors);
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
