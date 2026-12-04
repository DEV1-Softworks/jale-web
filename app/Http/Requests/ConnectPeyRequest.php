<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Data\PeyCredentialsData;
use App\Rules\ClabeNumber;
use App\Rules\PeyWebhookSecret;
use App\Support\Text;
use Dev1\Pey\Security\Secret;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The form a worker connects their Pey account with.
 *
 * None of its three fields is ever flashed back to the session: they are in
 * the exception handler's `dontFlash` list.
 */
final class ConnectPeyRequest extends FormRequest
{
    /**
     * The shortest key accepted. The app shows a key's last 4 characters, so
     * a key must be long enough for those to give nothing away.
     */
    public const API_KEY_MIN_LENGTH = 12;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // People type a CLABE in groups: "012 180 00123456789 9".
        $clabe = $this->input('clabe');

        if (is_string($clabe)) {
            $this->merge(['clabe' => str_replace([' ', '-'], '', $clabe)]);
        }
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            // Visible ASCII without spaces: what the SDK accepts as a key.
            'api_key' => ['required', 'string', 'min:'.self::API_KEY_MIN_LENGTH, 'max:255', 'regex:/^[\x21-\x7E]+$/D'],
            'webhook_secret' => ['required', 'string', 'max:255', new PeyWebhookSecret],
            'clabe' => ['required', 'string', new ClabeNumber],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'api_key.required' => Text::translate('Write your Pey key.'),
            'webhook_secret.required' => Text::translate('Write the webhook secret that Pey gives you.'),
            'clabe.required' => Text::translate('Write your CLABE.'),
            'api_key.min' => Text::translate('That key looks incomplete. Copy it whole from the Pey portal.'),
            'api_key.regex' => Text::translate('A Pey key has no spaces or accents. Copy it again from the Pey portal.'),
        ];
    }

    /**
     * Call it after validation only.
     */
    public function toData(): PeyCredentialsData
    {
        return new PeyCredentialsData(
            new Secret($this->string('api_key')->toString()),
            new Secret($this->string('webhook_secret')->toString()),
            new Secret($this->string('clabe')->toString()),
        );
    }
}
