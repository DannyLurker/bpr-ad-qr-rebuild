<?php

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => 1,
            'max_lobby_devices' => 1,
            'kiosk_idle_timeout_seconds' => 120,
            'pin_max_failed_attempts' => 5,
            'pin_lockout_minutes' => 15,
            'updated_by' => null,
        ];
    }

    /**
     * Upsert the singleton settings row idempotently for id = 1.
     *
     * @param  (callable(array<string, mixed>): array<string, mixed>)|array<string, mixed>  $attributes
     * @return EloquentCollection<int, Setting>|Setting
     */
    public function create($attributes = [], ?Model $parent = null): EloquentCollection|Setting
    {
        if (! empty($attributes)) {
            return $this->state($attributes)->create([], $parent);
        }

        $results = $this->make($attributes, $parent);

        if ($results instanceof Setting) {
            $persisted = $this->upsertSingletonSetting($results);
            $this->callAfterCreating(new Collection([$persisted]), $parent);

            return $persisted;
        }

        /** @var EloquentCollection<int, Setting> $persistedCollection */
        $persistedCollection = new EloquentCollection(
            $results->map(fn (Setting $setting): Setting => $this->upsertSingletonSetting($setting))->all(),
        );

        $this->callAfterCreating($persistedCollection, $parent);

        return $persistedCollection;
    }

    /**
     * Persist the singleton row via updateOrCreate when id is 1.
     */
    protected function upsertSingletonSetting(Setting $setting): Setting
    {
        if ($setting->id !== 1) {
            $setting->save();

            return $setting;
        }

        $persisted = Setting::query()->updateOrCreate(
            ['id' => 1],
            [
                'max_lobby_devices' => $setting->max_lobby_devices,
                'kiosk_idle_timeout_seconds' => $setting->kiosk_idle_timeout_seconds,
                'pin_max_failed_attempts' => $setting->pin_max_failed_attempts,
                'pin_lockout_minutes' => $setting->pin_lockout_minutes,
                'updated_by' => $setting->updated_by,
            ],
        );

        $this->createChildren($persisted);

        return $persisted;
    }
}
