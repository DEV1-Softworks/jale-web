# Front end: Blade, Alpine and Tailwind

## Who uses it

Workers and their clients, on low-end Android phones and slow 3G. The client opens a link from WhatsApp, has no account and installs nothing. Design for a 360 px wide screen first; desktop is the exception.

## Budget

- Under 50 KB of gzipped JavaScript on public pages. CI measures the built bundle and fails above it.
- Lighthouse mobile at 90 or more on `/q/{token}` and `/t/{slug}`.
- No web fonts, no CDN, no third-party script, no analytics. The system font stack is the font. `HomeTest` checks that pages load nothing from another origin.
- No SPA framework and no client-side router. Pages are server-rendered Blade; Alpine adds small behaviour.

## Blade

- Layouts: `<x-app-layout>` for signed-in workers, `<x-guest-layout>` for sign-in pages. Public client pages get their own minimal layout, without the worker navigation.
- Reuse the components in `resources/views/components/` before writing new markup. Extract a component when the same markup appears a third time.
- Print amounts with `@money($centavos)`. Never format money in a view, and never pass a float to one.
- Escape everything with `{{ }}`. `{!! !!}` needs a comment saying why the value is safe.
- Every form has `@csrf`. Every input has a `<label>`, an `autocomplete` value and, on phones, the right `inputmode` (`numeric` for phones, `decimal` for amounts).

## Alpine

- Alpine is for local state only: toggles, the quote item editor, the countdown, the polling of a payment status.
- Server state is the truth. Alpine never computes a total that is saved: the server recomputes every amount in centavos.
- Polling uses `fetch` every 4 seconds and stops on a final state and when the tab is hidden.
- Keep components in the Blade file while they are short. Move one to `resources/js/` and register it with `Alpine.data()` when it grows past a few lines, so it can be reused and so a strict Content Security Policy stays possible.

## Tailwind

- Tailwind 3 with `@tailwindcss/forms`, configured in `tailwind.config.js`. Utilities in the markup; no custom CSS unless a utility cannot express it.
- Touch targets are at least 44 px tall. Primary actions are full width on phones.
- Text contrast meets WCAG AA. Status is never shown by colour alone: add a word or an icon.

## Copy

- Spanish of Mexico, informal "tú", short sentences, no jargon: "anticipo", "saldo", "cotización", "cobro". Say "cobra con CoDi"; never suggest Jale is a Pey or Banco de México product.
- Phone numbers the viewer did not type are masked (`55 •••• ••78`).
