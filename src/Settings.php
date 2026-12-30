<?php

declare(strict_types=1);

namespace brightdesk\protecteddl;

use craft\base\Model;

final class Settings extends Model
{
    public bool $metrics = false;
    public string $path = 'download';
    public int $minutes = 60;
    public string $message = '';

    public function defineRules(): array
    {
        return [['metrics', 'boolean'], ['path', 'match', 'pattern' => '/\A[a-z0-9][a-z0-9\-\/]{0,60}\z/'], ['minutes', 'integer', 'min' => 1, 'max' => 525600], ['message', 'string', 'max' => 500]];
    }
}
