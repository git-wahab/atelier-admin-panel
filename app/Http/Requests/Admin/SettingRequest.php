<?php

namespace App\Http\Requests\Admin;

use App\Enums\SettingCast;
use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * The settings screen, submitted whole.
 *
 * The rules are built from the rows themselves rather than written out: the
 * table is key-value so a new setting needs no migration, and a rule list
 * naming each key would be the migration this design exists to avoid.
 */
class SettingRequest extends FormRequest
{
    /**
     * Every staff member has the same powers; the route's auth middleware is
     * the whole of the authorisation.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['settings' => ['array']];

        foreach ($this->stored() as $setting) {
            $rules['settings.'.$setting->key] = match ($setting->cast) {
                SettingCast::Integer => ['required', 'integer', 'min:0', 'max:100000000'],
                SettingCast::Boolean => ['boolean'],
                SettingCast::Json => ['nullable', 'string', 'max:2000'],
                SettingCast::String => ['nullable', 'string', 'max:5000'],
            };
        }

        return $rules;
    }

    /**
     * The name the screen gives the field, so an error names what the person
     * is looking at rather than the column it is stored in. Lower-cased
     * because `:attribute` lands mid-sentence.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->stored()
            ->mapWithKeys(fn (Setting $setting) => [
                'settings.'.$setting->key => Str::lcfirst($setting->label()),
            ])
            ->all();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /*
             * The one JSON setting holds a flat list of sizes, typed one to a
             * line. Another shape would need its own control and its own rule;
             * there is no general "edit any JSON" box here, because a staff
             * member typing braces into a textarea is a broken storefront.
             */
            foreach ($this->stored()->where('cast', SettingCast::Json) as $setting) {
                $lines = $this->lines((string) $this->input('settings.'.$setting->key, ''));

                foreach ($lines as $line) {
                    if (mb_strlen($line) <= 24) {
                        continue;
                    }

                    $validator->errors()->add(
                        'settings.'.$setting->key,
                        'Each line is one entry, and “'.mb_substr($line, 0, 24).'…” is too long to be one.',
                    );

                    break;
                }
            }
        });
    }

    /**
     * What to write, keyed by setting, already in the shape its cast stores.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];

        foreach ($this->stored() as $setting) {
            $raw = $this->input('settings.'.$setting->key);

            $values[$setting->key] = match ($setting->cast) {
                SettingCast::Integer => (int) $raw,
                SettingCast::Boolean => $this->boolean('settings.'.$setting->key),
                SettingCast::Json => $this->lines((string) $raw),
                SettingCast::String => $raw === null ? null : trim((string) $raw),
            };
        }

        return $values;
    }

    /**
     * The settings this form may write: the rows that exist, and only those.
     * A key posted that the table does not hold is ignored rather than created
     * — a setting is made by a seeder beside the code that reads it.
     *
     * @return Collection<int, Setting>
     */
    private function stored(): Collection
    {
        /** @var Collection<int, Setting> $settings */
        static $settings;

        return $settings ??= Setting::adminEditable()->get();
    }

    /**
     * @return list<string>
     */
    private function lines(string $value): array
    {
        return collect(preg_split('/\R/', $value) ?: [])
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->values()
            ->all();
    }
}
