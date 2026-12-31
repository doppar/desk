<?php

namespace Doppar\Desk\Pages;

use Doppar\Desk\Form\Fields\Field;
use Doppar\Desk\Form\Fields\KeyValueField;
use Doppar\Desk\Form\Fields\ListField;
use Doppar\Desk\Form\Fields\NumberField;
use Doppar\Desk\Form\Fields\PasswordField;
use Doppar\Desk\Form\Fields\RepeaterField;
use Doppar\Desk\Form\Fields\ToggleField;
use Doppar\Desk\Support\Json;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Facades\Crypt;
use Phaseolies\Support\Facades\Log;

class Setting extends Model
{
    protected $table = 'desk_settings';

    protected $primaryKey = 'page';

    protected $timeStamps = false;

    /**
     * @var array<string, Field>
     */
    protected array $deskFields = [];

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $deskValues = null;

    /**
     * @var array<string, mixed>
     */
    protected array $deskChanges = [];

    /**
     * Name the fields that this record holds
     *
     * @param array<string, Field> $fields
     * @return static
     */
    public function describe(array $fields): static
    {
        $this->deskFields = $fields;

        return $this;
    }

    /**
     * Show these values for fields that have none yet
     *
     * @param array<string, mixed> $values
     * @return static
     */
    public function fallBackTo(array $values): static
    {
        $this->deskValues = $this->stored() + $values;

        return $this;
    }

    /**
     * Get every value by the name of its field
     *
     * @return array<string, mixed>
     */
    public function stored(): array
    {
        return $this->deskChanges + ($this->deskValues ??= $this->decode());
    }

    /**
     * Get a value
     *
     * @param string $name
     * @return mixed
     */
    public function __get($name)
    {
        return $this->stored()[$name] ?? null;
    }

    /**
     * Change a value
     *
     * @param string $name
     * @param mixed $value
     * @return void
     */
    public function __set($name, $value)
    {
        $this->deskChanges[$name] = $this->tidy($this->deskFields[$name] ?? null, $value);
    }

    /**
     * Get the name of the page
     *
     * @return string|null
     */
    public function getKey(): ?string
    {
        $key = $this->attributes['page'] ?? null;

        return is_string($key) ? $key : null;
    }

    /**
     * Get every value, the way other entities give their columns
     *
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->stored();
    }

    /**
     * Determine if a form may fill a value
     *
     * @param string $attribute
     * @return bool
     */
    public function isCreatable(string $attribute): bool
    {
        return true;
    }

    /**
     * Save the changed values on top of what somebody else saved meanwhile
     *
     * @return bool
     */
    public function save(): bool
    {
        $page = (string) $this->getKey();
        $this->newQuery()->upsert([['page' => $page, 'content' => '{}']], 'page', [], true);
        $latest = $this->newQuery()->where('page', $page)->hold()->first();

        if (!$latest instanceof self) {
            return false;
        }

        $secrets = $latest->secrets();
        $values = $this->deskChanges + $latest->stored() + ($this->deskValues ?? []);

        foreach ($this->deskFields as $name => $field) {
            if ($field instanceof PasswordField && isset($values[$name]) && (isset($this->deskChanges[$name]) || !isset($secrets[$name]))) {
                $secrets[$name] = Crypt::encrypt($values[$name]);
            }
        }

        $this->newQuery()->where('page', $page)->update([
            'content' => Json::encode((object) array_diff_key($values, $secrets)),
            'secrets' => $secrets === [] ? null : Json::encode($secrets),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->deskValues = $values;
        $this->deskChanges = [];
        app(SettingStore::class)->flush();

        return true;
    }

    /**
     * Read the stored values, without secrets that another key encrypted
     *
     * @return array<string, mixed>
     */
    private function decode(): array
    {
        $values = $this->read('content');

        foreach ($this->secrets() as $name => $secret) {
            try {
                $plain = Crypt::decrypt($secret);
            } catch (\RuntimeException) {
                $plain = false;
            }

            if (is_string($plain)) {
                $values[$name] = $plain;
            } else {
                Log::error("The setting \"{$name}\" of the page \"{$this->getKey()}\" cannot be decrypted.");
            }
        }

        return $values;
    }

    /**
     * Get the secrets the way they are stored
     *
     * @return array<string, string>
     */
    private function secrets(): array
    {
        return array_filter($this->read('secrets'), is_string(...));
    }

    /**
     * Read a column that holds values by their name
     *
     * @param string $column
     * @return array<string, mixed>
     */
    private function read(string $column): array
    {
        $values = [];

        foreach (Json::decode($this->attributes[$column] ?? null) as $name => $value) {
            $values[(string) $name] = $value;
        }

        return $values;
    }

    /**
     * Give a value the type that code expects
     *
     * @param Field|null $field
     * @param mixed $value
     * @return mixed
     */
    protected function tidy(?Field $field, mixed $value): mixed
    {
        $isObject = $field instanceof KeyValueField || $field instanceof RepeaterField;
        $decoded = is_string($value) && ($isObject || $field instanceof ListField) ? json_decode($value, true) : null;

        return match (true) {
            $field instanceof ListField => $field->read(is_array($decoded) ? $decoded : $value),
            $isObject => is_array($decoded) ? $decoded : Json::decode($value),
            $value === null => null,
            $field instanceof ToggleField => (bool) $value,
            $field instanceof NumberField && is_numeric($value) => $value + 0,
            default => $value,
        };
    }
}
