{{--
    Cloudflare Turnstile widget. Included once per layout. Adds the widget to
    every form that posts to a protected path (config security.turnstile.paths),
    whatever the auth layout (boxed, free, focused) or modal it lives in.
    The token is checked on the server by App\Http\Middleware\VerifyTurnstile.
--}}
@php
    $kyTurnstile = app(\App\Services\Security\Turnstile::class);
    $kyTurnstilePaths = array_map(fn ($p) => '/' . ltrim($p, '/'), config('security.turnstile.paths', []));
@endphp
@if ($kyTurnstile->enabled())
    <style>
        .ky-turnstile { margin: 12px 0; min-height: 65px; }
    </style>
    <script>
        window.kyTurnstileInit = function () {
            var paths = @json($kyTurnstilePaths);
            document.querySelectorAll('form').forEach(function (form) {
                var action;
                try { action = new URL(form.getAttribute('action') || '', window.location.href).pathname.replace(/\/+$/, ''); }
                catch (e) { return; }
                if (paths.indexOf(action) === -1 || form.querySelector('.ky-turnstile')) { return; }

                var box = document.createElement('div');
                box.className = 'ky-turnstile';
                // Place it just above the submit button (a <button> with no type submits too).
                var submit = form.querySelector('[type="submit"], button:not([type])');
                var anchor = submit;
                while (anchor && anchor.parentNode !== form && anchor.parentNode.children.length === 1) {
                    anchor = anchor.parentNode;
                }
                if (anchor && form.contains(anchor)) {
                    anchor.parentNode.insertBefore(box, anchor);
                } else {
                    form.appendChild(box);
                }
                window.turnstile.render(box, {
                    sitekey: @json($kyTurnstile->siteKey()),
                    size: 'flexible',
                    theme: 'light'
                });
            });
        };
    </script>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=kyTurnstileInit" async defer></script>
@endif
