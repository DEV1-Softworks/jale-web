<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Mensajes de validación (español de México)
    |--------------------------------------------------------------------------
    |
    | Mismas claves que el archivo en inglés del framework. Una clave que falte
    | aquí se muestra en inglés (el idioma de respaldo).
    |
    */

    'accepted' => 'Debes aceptar :attribute.',
    'accepted_if' => 'Debes aceptar :attribute cuando :other sea :value.',
    'active_url' => ':Attribute debe ser una URL válida.',
    'after' => ':Attribute debe ser una fecha posterior a :date.',
    'after_or_equal' => ':Attribute debe ser una fecha posterior o igual a :date.',
    'alpha' => ':Attribute solo puede contener letras.',
    'alpha_dash' => ':Attribute solo puede contener letras, números, guiones y guiones bajos.',
    'alpha_num' => ':Attribute solo puede contener letras y números.',
    'any_of' => ':Attribute no es válido.',
    'array' => ':Attribute debe ser una lista.',
    'array_keys' => ':Attribute solo puede contener estas claves: :values.',
    'ascii' => ':Attribute solo puede contener letras, números y símbolos sin acentos.',
    'base64' => ':Attribute debe ser una cadena Base64 válida.',
    'before' => ':Attribute debe ser una fecha anterior a :date.',
    'before_or_equal' => ':Attribute debe ser una fecha anterior o igual a :date.',
    'between' => [
        'array' => ':Attribute debe tener entre :min y :max elementos.',
        'file' => ':Attribute debe pesar entre :min y :max kilobytes.',
        'numeric' => ':Attribute debe estar entre :min y :max.',
        'string' => ':Attribute debe tener entre :min y :max caracteres.',
    ],
    'boolean' => ':Attribute debe ser verdadero o falso.',
    'can' => ':Attribute contiene un valor no autorizado.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'contains' => 'A :attribute le falta un valor obligatorio.',
    'current_password' => 'La contraseña es incorrecta.',
    'date' => ':Attribute debe ser una fecha válida.',
    'date_equals' => ':Attribute debe ser una fecha igual a :date.',
    'date_format' => ':Attribute debe tener el formato :format.',
    'decimal' => ':Attribute debe tener :decimal decimales.',
    'declined' => 'Debes rechazar :attribute.',
    'declined_if' => 'Debes rechazar :attribute cuando :other sea :value.',
    'different' => ':Attribute y :other deben ser diferentes.',
    'digits' => ':Attribute debe tener :digits dígitos.',
    'digits_between' => ':Attribute debe tener entre :min y :max dígitos.',
    'dimensions' => 'Las dimensiones de la imagen :attribute no son válidas.',
    'distinct' => ':Attribute tiene un valor repetido.',
    'doesnt_contain' => ':Attribute no debe contener ninguno de estos valores: :values.',
    'doesnt_end_with' => ':Attribute no debe terminar con ninguno de estos valores: :values.',
    'doesnt_start_with' => ':Attribute no debe empezar con ninguno de estos valores: :values.',
    'email' => ':Attribute debe ser un correo electrónico válido.',
    'encoding' => ':Attribute debe estar codificado en :encoding.',
    'ends_with' => ':Attribute debe terminar con uno de estos valores: :values.',
    'enum' => 'El valor elegido para :attribute no es válido.',
    'exists' => 'El valor elegido para :attribute no es válido.',
    'extensions' => ':Attribute debe tener una de estas extensiones: :values.',
    'file' => ':Attribute debe ser un archivo.',
    'filled' => ':Attribute debe tener un valor.',
    'gt' => [
        'array' => ':Attribute debe tener más de :value elementos.',
        'file' => ':Attribute debe pesar más de :value kilobytes.',
        'numeric' => ':Attribute debe ser mayor que :value.',
        'string' => ':Attribute debe tener más de :value caracteres.',
    ],
    'gte' => [
        'array' => ':Attribute debe tener :value elementos o más.',
        'file' => ':Attribute debe pesar :value kilobytes o más.',
        'numeric' => ':Attribute debe ser mayor o igual que :value.',
        'string' => ':Attribute debe tener :value caracteres o más.',
    ],
    'hex_color' => ':Attribute debe ser un color hexadecimal válido.',
    'image' => ':Attribute debe ser una imagen.',
    'in' => 'El valor elegido para :attribute no es válido.',
    'in_array' => ':Attribute debe existir en :other.',
    'in_array_keys' => ':Attribute debe contener al menos una de estas claves: :values.',
    'integer' => ':Attribute debe ser un número entero.',
    'ip' => ':Attribute debe ser una dirección IP válida.',
    'ipv4' => ':Attribute debe ser una dirección IPv4 válida.',
    'ipv6' => ':Attribute debe ser una dirección IPv6 válida.',
    'json' => ':Attribute debe ser una cadena JSON válida.',
    'list' => ':Attribute debe ser una lista.',
    'lowercase' => ':Attribute debe estar en minúsculas.',
    'lt' => [
        'array' => ':Attribute debe tener menos de :value elementos.',
        'file' => ':Attribute debe pesar menos de :value kilobytes.',
        'numeric' => ':Attribute debe ser menor que :value.',
        'string' => ':Attribute debe tener menos de :value caracteres.',
    ],
    'lte' => [
        'array' => ':Attribute no debe tener más de :value elementos.',
        'file' => ':Attribute debe pesar :value kilobytes o menos.',
        'numeric' => ':Attribute debe ser menor o igual que :value.',
        'string' => ':Attribute debe tener :value caracteres o menos.',
    ],
    'mac_address' => ':Attribute debe ser una dirección MAC válida.',
    'max' => [
        'array' => ':Attribute no debe tener más de :max elementos.',
        'file' => ':Attribute no debe pesar más de :max kilobytes.',
        'numeric' => ':Attribute no debe ser mayor que :max.',
        'string' => ':Attribute no debe tener más de :max caracteres.',
    ],
    'max_digits' => ':Attribute no debe tener más de :max dígitos.',
    'mimes' => ':Attribute debe ser un archivo de tipo: :values.',
    'mimetypes' => ':Attribute debe ser un archivo de tipo: :values.',
    'min' => [
        'array' => ':Attribute debe tener al menos :min elementos.',
        'file' => ':Attribute debe pesar al menos :min kilobytes.',
        'numeric' => ':Attribute debe ser al menos :min.',
        'string' => ':Attribute debe tener al menos :min caracteres.',
    ],
    'min_digits' => ':Attribute debe tener al menos :min dígitos.',
    'missing' => ':Attribute no debe estar presente.',
    'missing_if' => ':Attribute no debe estar presente cuando :other sea :value.',
    'missing_unless' => ':Attribute no debe estar presente, a menos que :other sea :value.',
    'missing_with' => ':Attribute no debe estar presente cuando :values esté presente.',
    'missing_with_all' => ':Attribute no debe estar presente cuando :values estén presentes.',
    'multiple_of' => ':Attribute debe ser un múltiplo de :value.',
    'not_in' => 'El valor elegido para :attribute no es válido.',
    'not_regex' => 'El formato de :attribute no es válido.',
    'numeric' => ':Attribute debe ser un número.',
    'password' => [
        'letters' => ':Attribute debe contener al menos una letra.',
        'mixed' => ':Attribute debe contener al menos una mayúscula y una minúscula.',
        'numbers' => ':Attribute debe contener al menos un número.',
        'symbols' => ':Attribute debe contener al menos un símbolo.',
        'uncompromised' => 'Esta :attribute apareció en una filtración de datos. Elige otra.',
    ],
    'present' => ':Attribute debe estar presente.',
    'present_if' => ':Attribute debe estar presente cuando :other sea :value.',
    'present_unless' => ':Attribute debe estar presente, a menos que :other sea :value.',
    'present_with' => ':Attribute debe estar presente cuando :values esté presente.',
    'present_with_all' => ':Attribute debe estar presente cuando :values estén presentes.',
    'prohibited' => ':Attribute no está permitido.',
    'prohibited_if' => ':Attribute no está permitido cuando :other sea :value.',
    'prohibited_if_accepted' => ':Attribute no está permitido cuando :other esté aceptado.',
    'prohibited_if_declined' => ':Attribute no está permitido cuando :other esté rechazado.',
    'prohibited_unless' => ':Attribute no está permitido, a menos que :other esté en :values.',
    'prohibits' => ':Attribute no permite que :other esté presente.',
    'regex' => 'El formato de :attribute no es válido.',
    'required' => ':Attribute es obligatorio.',
    'required_array_keys' => ':Attribute debe contener entradas para: :values.',
    'required_if' => ':Attribute es obligatorio cuando :other sea :value.',
    'required_if_accepted' => ':Attribute es obligatorio cuando :other esté aceptado.',
    'required_if_declined' => ':Attribute es obligatorio cuando :other esté rechazado.',
    'required_unless' => ':Attribute es obligatorio, a menos que :other esté en :values.',
    'required_with' => ':Attribute es obligatorio cuando :values esté presente.',
    'required_with_all' => ':Attribute es obligatorio cuando :values estén presentes.',
    'required_without' => ':Attribute es obligatorio cuando :values no esté presente.',
    'required_without_all' => ':Attribute es obligatorio cuando ninguno de :values esté presente.',
    'same' => ':Attribute debe coincidir con :other.',
    'size' => [
        'array' => ':Attribute debe contener :size elementos.',
        'file' => ':Attribute debe pesar :size kilobytes.',
        'numeric' => ':Attribute debe ser :size.',
        'string' => ':Attribute debe tener :size caracteres.',
    ],
    'starts_with' => ':Attribute debe empezar con uno de estos valores: :values.',
    'string' => ':Attribute debe ser texto.',
    'timezone' => ':Attribute debe ser una zona horaria válida.',
    'unique' => ':Attribute ya está en uso.',
    'uploaded' => 'No se pudo subir :attribute.',
    'uppercase' => ':Attribute debe estar en mayúsculas.',
    'url' => ':Attribute debe ser una URL válida.',
    'ulid' => ':Attribute debe ser un ULID válido.',
    'uuid' => ':Attribute debe ser un UUID válido.',

    /*
    |--------------------------------------------------------------------------
    | Nombres de los campos
    |--------------------------------------------------------------------------
    |
    | Reemplazan a :attribute, para que los mensajes digan "el nombre" y no
    | "name". Van en minúscula y con artículo: los mensajes usan :Attribute cuando
    | el campo abre la frase.
    |
    */

    'attributes' => [
        'name' => 'el nombre',
        'email' => 'el correo electrónico',
        'password' => 'la contraseña',
        'password_confirmation' => 'la confirmación de la contraseña',
        'current_password' => 'la contraseña actual',
        'phone' => 'el teléfono',
        'trade' => 'el oficio',
        'zone' => 'la zona',
        'slug' => 'el enlace',
        'bio' => 'la descripción',
        'message' => 'el mensaje',
        'privacy' => 'el aviso de privacidad',
    ],

];
