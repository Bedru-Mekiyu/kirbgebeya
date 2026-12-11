    <style>
        /* Customer login: split layout. Left = green "market stall" panel built from real product photos
           (or the admin "customer login page image" if one is set). Right = focused form column. */
        .kg-auth { min-height: 100vh; display: flex; background: #fff; }
        .kg-auth-panel {
            flex: 0 0 52%; position: relative; overflow: hidden;
            background: var(--primary); color: #fff;
            display: flex; flex-direction: column; justify-content: center;
            padding: 56px clamp(40px, 5vw, 80px);
        }
        .kg-auth-panel--image { padding: 0; }
        .kg-auth-panel--image img { width: 100%; height: 100%; object-fit: cover; }
        .kg-mosaic {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px;
            max-width: 560px; margin-bottom: 44px;
        }
        .kg-mosaic figure { margin: 0; aspect-ratio: 1 / 1; border-radius: 14px; overflow: hidden; background: rgba(255, 255, 255, .12); }
        .kg-mosaic figure:nth-child(2), .kg-mosaic figure:nth-child(5) { transform: translateY(22px); }
        .kg-mosaic img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .kg-auth-tagline { font-size: clamp(26px, 2.4vw, 36px); line-height: 1.15; font-weight: 700; max-width: 16ch; margin: 0 0 12px; letter-spacing: -.01em; }
        .kg-auth-sub { font-size: 15px; line-height: 1.55; color: rgba(255, 255, 255, .8); max-width: 42ch; margin: 0; }

        .kg-auth-main { flex: 1 1 auto; display: flex; flex-direction: column; padding: 28px clamp(20px, 4vw, 56px); }
        .kg-auth-back { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 600; color: #1c1c1c; align-self: flex-start; }
        .kg-auth-back:hover { color: var(--primary); text-decoration: none; }
        .kg-auth-back i { font-size: 18px; }
        .kg-auth-form { width: 100%; max-width: 400px; margin: auto; padding: 32px 0; }
        .kg-auth-logo { height: 40px; width: auto; margin-bottom: 28px; }
        .kg-auth-title { font-size: 28px; line-height: 1.2; font-weight: 700; color: #1c1c1c; margin: 0 0 8px; letter-spacing: -.01em; }
        .kg-auth-lead { font-size: 15px; line-height: 1.5; color: #6b6b6b; margin: 0 0 28px; }

        .kg-auth-form label.kg-label { display: block; font-size: 13px; font-weight: 600; color: #1c1c1c; margin-bottom: 6px; }
        .kg-auth-form .form-control {
            height: 48px; border-radius: 10px !important; border: 1px solid #e0e0e0;
            padding: 0 14px; font-size: 15px; color: #1c1c1c; box-shadow: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .kg-auth-form .form-control::placeholder { color: #9a9a9a; }
        .kg-auth-form .form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(0, 0, 0, .06); }
        .kg-auth-form .form-control.is-invalid { border-color: #dc3545; background-image: none; padding-right: 14px; } /* no Bootstrap error icon: it collides with the eye toggle */
        .kg-auth-form .position-relative > .form-control.is-invalid { padding-right: 46px; }
        .kg-auth-form .form-group { margin-bottom: 18px; }
        .kg-auth-form .password-toggle { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 22px; color: #6b6b6b; cursor: pointer; }
        .kg-auth-form .position-relative > .form-control { padding-right: 46px; } /* room for the show-password eye */
        .kg-auth-row { display: flex; align-items: center; justify-content: space-between; margin: 4px 0 24px; }
        .kg-auth-row .aiz-checkbox { margin: 0; }
        .kg-auth-row .aiz-checkbox span:first-of-type { font-size: 14px; color: #1c1c1c; }
        .kg-auth-link { font-size: 14px; font-weight: 600; color: var(--primary); }
        .kg-auth-link:hover { text-decoration: underline; color: var(--primary); }
        .kg-auth-submit { height: 48px; border-radius: 10px !important; font-size: 15px; font-weight: 600; }
        .kg-auth-form :focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

        .kg-auth-or { display: flex; align-items: center; gap: 12px; color: #6b6b6b; font-size: 13px; margin: 24px 0 16px; }
        .kg-auth-or::before, .kg-auth-or::after { content: ""; flex: 1; height: 1px; background: #e0e0e0; }
        .kg-social { display: grid; gap: 10px; }
        .kg-social a {
            display: flex; align-items: center; justify-content: center; gap: 10px;
            height: 46px; border: 1px solid #e0e0e0; border-radius: 10px;
            font-size: 14px; font-weight: 600; color: #1c1c1c;
        }
        .kg-social a:hover { border-color: #1c1c1c; text-decoration: none; }
        .kg-social i { font-size: 20px; }
        .kg-auth-fieldset { border: 0; padding: 0; margin: 0 0 8px; min-width: 0; }
        .kg-auth-fieldset + .kg-auth-fieldset { border-top: 1px solid #ececec; padding-top: 22px; margin-top: 6px; }
        .kg-auth-fieldset legend { float: left; width: 100%; padding: 0; font-size: 16px; font-weight: 700; color: #1c1c1c; margin-bottom: 14px; } /* float keeps it off the divider line */
        .kg-auth-fieldset legend + * { clear: both; }
        .kg-auth-hint { display: block; font-size: 13px; color: #6b6b6b; margin-top: 6px; }
        .kg-auth-form .invalid-feedback { font-size: 13px; }
        .kg-auth-terms { margin: 6px 0 24px; }
        .kg-auth-terms .aiz-checkbox { margin: 0; font-size: 14px; line-height: 1.5; color: #1c1c1c; }
        .kg-auth-terms a { color: var(--primary); font-weight: 600; }
        .kg-auth-form .g-recaptcha { margin-bottom: 4px; }
        .kg-auth-switch { font-size: 14px; color: #6b6b6b; text-align: center; margin: 28px 0 0; }

        @media (max-width: 991.98px) {
            .kg-auth-panel { display: none; }
            .kg-auth-main { padding: 20px; }
            .kg-auth-form { padding-top: 24px; }
        }
        @media (prefers-reduced-motion: reduce) { .kg-auth-form .form-control { transition: none; } }
    </style>
