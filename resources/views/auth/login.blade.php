{{--
    iTOUR — Davao Oriental Tourism Information System

    Purpose: Sign-in page for PTO, LGU and Establishment accounts. Full-screen
    destination photo with the sign-in card on the right (desktop), or a photo
    strip with the form in a sheet below it (tablet and mobile). Styles live in
    resources/css/login.css; behavior in initLoginForm() (resources/js/app.js).
    Programmer/s: iTOUR Development Team
    Copyright (c) 2026 iTOUR Development Team. All rights reserved.
--}}
@php
    // Photo of the day: one approved destination photo per weekday, cycling
    // through the list (Asia/Manila time, config/app.php). Each photo has a
    // 1920px WebP for desktop and, where one exists, a smaller portrait WebP
    // for phones. Credits come from config/photo_credits.php.
    $arrPhotos = [
        ['name' => 'hero-dahican-sunrise', 'title' => 'Dahican Beach', 'place' => 'Mati City, Davao Oriental', 'position' => '50% 50%'],
        ['name' => 'slide1', 'title' => 'White sandbar and reef', 'place' => 'Davao Oriental coast', 'position' => '50% 55%'],
        ['name' => 'slide4', 'title' => 'Island cove', 'place' => 'Davao Oriental', 'position' => '50% 50%'],
        ['name' => 'slide5', 'title' => 'Seaside viewpoint', 'place' => 'Davao Oriental', 'position' => '60% 40%'],
    ];
    $arrPhoto = $arrPhotos[(now()->dayOfWeekIso - 1) % count($arrPhotos)];
    $strCredit = config('photo_credits.hero_slides')[$arrPhoto['name']]['credit_short'] ?? null;
    $strTurnstileError = $errors->first('cf-turnstile-response');
    $strFormError = $strTurnstileError ?: $errors->first();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Sign In · iTOUR Davao Oriental</title>
        <x-pwa-head />

        @fonts
        <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler-icons/3.46.0/tabler-icons.min.css">

        @vite(['resources/css/app.css', 'resources/css/login.css', 'resources/js/app.js'])

        <script id="turnstile-script" src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    </head>
    <body class="login-page">
        {{-- Photo of the day. Decorative (the caption names the place); the
             solid #24524C behind it shows while it loads. --}}
        <div class="login-photo" aria-hidden="true">
            <picture>
                @if (file_exists(public_path('storage/itour-images/'.$arrPhoto['name'].'-portrait.webp')))
                    <source media="(max-width: 767px)" srcset="{{ asset('storage/itour-images/'.$arrPhoto['name'].'-portrait.webp') }}">
                @endif
                <img
                    src="{{ asset('storage/itour-images/'.$arrPhoto['name'].'-1920.webp') }}"
                    alt=""
                    fetchpriority="high"
                    decoding="async"
                    class="login-photo__img"
                    style="object-position: {{ $arrPhoto['position'] }};"
                >
            </picture>
            <div class="login-photo__overlay"></div>
        </div>

        <header class="login-header">
            <a href="{{ url('/') }}" class="login-brand">
                <x-logo :dark="true" class="login-brand__logo" />
                <span class="login-brand__sub">Davao Oriental</span>
                <span class="login-sr-only">— go to the public tourism site</span>
            </a>
            <a href="{{ url('/') }}" class="login-header__link">
                Visit the public tourism site <span aria-hidden="true">→</span>
            </a>
        </header>

        <main class="login-main">
            <section class="login-card" aria-labelledby="login-heading">
                <h1 id="login-heading" class="login-card__title">
                    <span class="login-only-wide">Welcome back</span>
                    <span class="login-only-narrow">Sign in</span>
                </h1>
                <p class="login-card__lead">Sign in to iTOUR — for PTO, LGU tourism offices and accredited establishments.</p>

                @if (session('status'))
                    <div class="login-alert login-alert--success" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                {{-- Server-side errors (credentials, verification, lockout). --}}
                <div
                    id="login-error"
                    class="login-alert login-alert--error"
                    role="alert"
                    @if (! $strFormError) hidden @endif
                >
                    <i class="ti ti-alert-circle" aria-hidden="true"></i>
                    <span data-login-error-text>{{ $strFormError }}</span>
                </div>

                <form id="login-form" method="POST" action="{{ route('login.store') }}" class="login-form" novalidate>
                    @csrf

                    <div class="login-field">
                        <label for="email" class="login-label">Email</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            placeholder="name@example.com"
                            required
                            autofocus
                            autocomplete="username"
                            inputmode="email"
                            aria-describedby="email-error"
                            aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                            class="login-input"
                        >
                        <p id="email-error" class="login-field__error" data-field-error hidden></p>
                    </div>

                    {{-- The Forgot password link comes after the password
                         field in the markup (so Tab goes email → password →
                         show/hide) but sits on the label row visually. --}}
                    <div class="login-field login-field--password">
                        <label for="password" class="login-label">Password</label>
                        <div data-password-field class="login-password">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                placeholder="Enter your password"
                                required
                                autocomplete="current-password"
                                aria-describedby="password-error password-caps"
                                aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                                class="login-input login-input--with-button"
                            >
                            <button
                                type="button"
                                data-password-toggle
                                aria-pressed="false"
                                aria-label="Show password"
                                aria-controls="password"
                                class="login-password__toggle"
                            >
                                <i class="ti ti-eye" data-icon-show aria-hidden="true"></i>
                                <i class="ti ti-eye-off hidden" data-icon-hide aria-hidden="true"></i>
                            </button>
                        </div>
                        <p id="password-caps" class="login-field__hint" data-caps-warning aria-live="polite" hidden>
                            <i class="ti ti-arrow-big-up-line" aria-hidden="true"></i>
                            Caps Lock is on.
                        </p>
                        <p id="password-error" class="login-field__error" data-field-error hidden></p>
                        <a href="{{ route('password.request') }}" class="login-link login-field__aside">Forgot password?</a>
                    </div>

                    <label class="login-check">
                        <input type="checkbox" name="remember" value="1" class="login-check__box" @checked(old('remember'))>
                        <span>Keep me signed in on this device</span>
                    </label>

                    {{-- Cloudflare Turnstile, Managed mode, always visible,
                         full width of the form. Site key only — the token is
                         verified server-side (App\Rules\Turnstile) on every
                         sign-in. The message below it shows when the widget
                         or its script fails (initLoginForm, app.js). --}}
                    <div
                        class="cf-turnstile login-turnstile"
                        data-sitekey="{{ config('services.turnstile.site_key') }}"
                        data-appearance="always"
                        data-theme="light"
                        data-size="flexible"
                        data-callback="itourLoginTurnstileReady"
                        data-expired-callback="itourLoginTurnstileExpired"
                        data-before-interactive-callback="itourLoginTurnstileInteractive"
                        data-error-callback="itourLoginTurnstileFailed"
                    ></div>
                    <p id="turnstile-error" class="login-field__error login-turnstile-error" data-turnstile-error role="alert" hidden>
                        <i class="ti ti-alert-circle" aria-hidden="true"></i>
                        We couldn't verify your connection. Refresh the page and try again.
                    </p>

                    <button type="submit" id="login-submit" class="login-submit">
                        <i class="ti ti-loader-2 hidden login-submit__spinner" data-submit-spinner aria-hidden="true"></i>
                        <span data-submit-label>Sign in</span>
                    </button>
                </form>

                <nav class="login-card__footer" aria-label="More links">
                    <a href="{{ url('/') }}" class="login-link login-only-narrow"><span aria-hidden="true">←</span> Public site</a>
                    <a href="{{ route('privacy') }}" class="login-link login-link--muted">Data Privacy Notice</a>
                </nav>
            </section>
        </main>

        <aside class="login-caption" aria-label="Photo of the day">
            <p class="login-caption__label">Photo of the day</p>
            <p class="login-caption__title">{{ $arrPhoto['title'] }}</p>
            <p class="login-caption__place">
                {{ $arrPhoto['place'] }}
                @if ($strCredit)
                    <span class="login-caption__credit">· Photo: {{ $strCredit }}</span>
                @endif
            </p>
        </aside>
    </body>
</html>
