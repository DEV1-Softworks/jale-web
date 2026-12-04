<x-public-layout title="Aviso de privacidad" description="Qué datos guarda Jale, para qué y cómo pedir que se borren.">
    <article class="space-y-5 rounded-lg bg-white p-5 text-sm text-gray-700 shadow-sm">
        <header>
            <h1 class="text-2xl font-semibold text-gray-900">Aviso de privacidad</h1>
            <p class="mt-1 text-gray-600">Última actualización: 4 de diciembre de 2026.</p>
        </header>

        <p>
            Jale es una herramienta para que personas que trabajan por su cuenta envíen cotizaciones y cobren con CoDi.
            Es un proyecto independiente: no es un producto oficial de Pey ni de Banco de México.
        </p>

        <section>
            <h2 class="text-base font-semibold text-gray-900">Qué datos guardamos</h2>
            <ul class="mt-2 list-disc space-y-1 ps-5">
                <li>Si pides una cotización: tu nombre, tu teléfono y el mensaje que escribes.</li>
                <li>Si aceptas una cotización: el nombre y el teléfono que escribes al aceptarla, para que el trabajador pueda enviarte el cobro con CoDi.</li>
                <li>De cada pago: el monto, la fecha, la forma de pago y el número de transacción de Pey. No guardamos la cuenta bancaria de quien paga.</li>
                <li>Si eres trabajador y creas una cuenta: tu nombre, correo, teléfono, oficio, zona y la descripción que escribas.</li>
                <li>Si eres trabajador y conectas tu cuenta de Pey: tu llave de Pey, tu clave de avisos y la CLABE de la cuenta donde recibes tus cobros. Las guardamos cifradas y, una vez guardadas, solo mostramos sus últimos 4 caracteres.</li>
            </ul>
            <p class="mt-2">No pedimos ni guardamos datos de tarjetas ni contraseñas de tu banco.</p>
        </section>

        <section>
            <h2 class="text-base font-semibold text-gray-900">Para qué los usamos</h2>
            <ul class="mt-2 list-disc space-y-1 ps-5">
                <li>Tu solicitud se entrega solo al trabajador al que se la enviaste, para que te contacte y te cotice.</li>
                <li>La llave de Pey de un trabajador se usa solo para crear y consultar sus propios cobros. El dinero llega directo a su cuenta: Jale nunca lo recibe.</li>
                <li>No vendemos tus datos ni los usamos para publicidad.</li>
                <li>No usamos herramientas de rastreo ni analítica de terceros. Solo usamos las cookies necesarias para que los formularios y el inicio de sesión funcionen.</li>
            </ul>
        </section>

        <section>
            <h2 class="text-base font-semibold text-gray-900">Quién los ve</h2>
            <p class="mt-2">
                Solo el trabajador al que le escribiste. Tu teléfono nunca aparece en páginas públicas ni en los correos que enviamos.
            </p>
            <p class="mt-2">
                Cuando pides pagar con una notificación de CoDi, tu teléfono y el monto se envían a Pey, el servicio con el que
                ese trabajador cobra, para que tu banco te muestre el cobro. No se envían a nadie más.
            </p>
            <p class="mt-2">
                El recibo de una cotización aceptada muestra tu nombre, lo acordado y los pagos, sin tu teléfono.
                Lo ve quien tenga su enlace: tú, el trabajador y las personas a quienes ustedes se lo compartan.
            </p>
        </section>

        <section>
            <h2 class="text-base font-semibold text-gray-900">Cuánto tiempo los guardamos</h2>
            <p class="mt-2">
                Mientras el trabajador conserve su cuenta en Jale, o hasta que nos pidas borrarlos. Cuando un trabajador
                elimina su cuenta, se borran también sus cotizaciones, sus solicitudes y sus cobros.
            </p>
            <p class="mt-2">
                Las copias de seguridad se borran solas a los pocos días. Pey y tu banco guardan sus propios registros
                de cada pago: esos no los podemos borrar nosotros.
            </p>
        </section>

        <section>
            <h2 class="text-base font-semibold text-gray-900">Cómo pedir que los borremos</h2>
            <p class="mt-2">
                Escríbenos a
                <a href="mailto:{{ config('mail.from.address') }}" class="underline">{{ config('mail.from.address') }}</a>
                y dinos el teléfono que usaste. Borramos tus datos y te avisamos.
            </p>
            <p class="mt-2">
                Si eres trabajador, puedes eliminar tu cuenta y todos sus datos desde tu perfil.
            </p>
        </section>
    </article>
</x-public-layout>
