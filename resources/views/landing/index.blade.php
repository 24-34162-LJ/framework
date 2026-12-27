{{--
    FILE PURPOSE
    File   : resources/views/landing/index.blade.php
    Feature: Landing page
    Purpose: Public landing (home) page.
--}}

<!doctype html>
<html lang="en" data-type="service" data-radius="soft" data-buttons="tonal" data-motion>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <x-pwa-head />
    <title>Astra Cargo: customs broker and trucking in Imus, Cavite</title>
    <meta name="description"
        content="Astra Cargo Impex Solutions, a customs broker in Imus, Cavite since 2023: customs clearance, tariff classification, documents, duties and trucking, with every step in a client portal.">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Astra Cargo">
    <meta property="og:title" content="Astra Cargo: customs broker and trucking in Imus, Cavite">
    <meta property="og:description"
        content="Customs clearance, documents, duties and trucking, with every step in a client portal.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('assets/images/landing/share.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="A container ship at sea, seen from above">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="site-kind" content="other">
    <meta name="page-type" content="service">
    <link rel="icon" type="image/png" href="{{ asset('assets/images/favicon-32.png') }}?v=2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Fira+Sans:wght@400;500;600;700&family=Fira+Code:wght@400;500&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/taste/system.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('assets/taste/ui/cards.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/taste/motion/motion.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/taste/layout/layout.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/taste/icons/icon.css') }}">
    <style>
        :root {
            --p-bg: #f0f3fa;
            --p-surface: #d5deef;
            --p-ink: #1e2f4d;
            --p-muted: #4f5f78;
            --p-accent: #395886;
            --p-accent-ink: var(--p-bg);
            --p-action: var(--p-accent);
            --p-action-ink: var(--p-bg);
            --p-inv-bg: var(--p-ink);
            --p-inv-surface: #2b4269;
            --p-inv-ink: var(--p-bg);
            --p-inv-muted: #b1c9ef;
            --p-inv-accent: var(--p-bg);
            --p-inv-accent-ink: var(--p-ink);
            --p-inv-action: var(--p-bg);
            --p-inv-action-ink: var(--p-ink);
            --font-display: "Fira Sans", system-ui, -apple-system, "Segoe UI", sans-serif;
            --font-text: "Fira Sans", system-ui, -apple-system, "Segoe UI", sans-serif;
            --font-mono: "Fira Code", ui-monospace, Consolas, monospace;
            --display-weight: 600;
            --display-tracking: -0.02em;
            --display-tracking-xl: -0.026em;
        }

        /* the backdrop behind the product cards (process and portal panels): the design system defaults to
   sand (#d9ccb7); use the site's blue palette instead */
        :root:root,
        :root[data-ground] {
            --ground-bg: var(--p-inv-muted);
            --ground-surface: var(--p-surface);
            --ground-ink: var(--p-ink);
            --ground-muted: var(--p-muted);
            --ground-accent: var(--p-accent);
        }
    </style>
    <link rel="stylesheet" href="{{ asset('assets/taste/ui/base.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/taste/ui/files/fragment.css') }}">
    <!-- page CSS: only what sits inside a visual and the kit lacks -->
    <style>
        .skip-link {
            position: fixed;
            z-index: 1000;
            top: 8px;
            left: 8px;
            padding: 12px 20px;
            border-radius: 6px;
            background: var(--p-ink);
            color: var(--p-bg);
            font-weight: 500;
            transform: translateY(-200%);
        }

        .skip-link:focus {
            transform: none;
        }

        main:focus {
            outline: 0;
        }

        .nav__logo img {
            width: 32px;
            height: 32px;
            object-fit: contain;
        }

        @media (max-width: 1023px) {
            .hero-visual {
                --ratio: 66%;
            }
        }

        @media (max-width: 639px) {
            #portal .portal-points {
                display: none;
            }

            /* one sign-in button on the first phone screen: the bar's returns once the hero's has left */
            .nav.is-at-hero .nav__actions .btn--primary {
                visibility: hidden;
            }
        }

        /* the portal panel runs to the screen's foot on desktop */
        @media (min-width: 1024px) {
            #portal .wrap>.grid {
                flex: 1 1 auto;
                min-height: 0;
                align-items: stretch;
            }

            #portal .frame--split {
                height: 100%;
            }
        }

        /* services: one full-width list, no picture; the names are the size of small headings */
        #services .rows>li {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: baseline;
            padding-block: 20px;
        }

        /* the row rules are drawn elements, so they can draw in from the left */
        #services .rows>li {
            position: relative;
            border-color: transparent;
        }

        #services .rows>li::after,
        #services .rows>li:first-child::before {
            content: "";
            position: absolute;
            inset: auto 0 -1px;
            height: 1px;
            background: var(--line);
            transform-origin: 0 0;
        }

        #services .rows>li:first-child::before {
            inset: -1px 0 auto;
        }

        #services .rows>li:first-child {
            border-top: 1px solid transparent;
            padding-top: 20px;
        }

        #services .rows__name {
            font-size: 22px;
            line-height: 1.3;
        }

        #services .rows>li>p {
            grid-column: auto;
            grid-row: auto;
            margin: 0;
        }

        @media (max-width: 767px) {
            #services .rows>li {
                grid-template-columns: minmax(0, 1fr);
                padding-block: 16px;
            }

            #services .rows__name {
                font-size: 18px;
            }
        }

        /* about: the words, one wide photograph, then the facts */
        .about-photo {
            position: relative;
            height: clamp(220px, 44svh, 420px);
            margin: 0;
            overflow: hidden;
            border-radius: 16px;
        }

        .about-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: 50% 84%;
        }

        .about-facts {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--s-5);
            margin: var(--s-6) 0 0;
        }

        .about-facts dt {
            color: var(--muted);
            font-size: var(--t-small);
        }

        .about-facts dd {
            margin: 4px 0 0;
            font-weight: 500;
        }

        #about .section-head {
            max-width: none;
        }

        @media (min-width: 1024px) {
            #about .section-head {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: var(--s-6);
                align-items: end;
            }
        }

        /* these three end where their content ends, instead of padding out a whole screen */
        main>:is(#services, #about, #process).section.section,
        footer.footer.footer.closing {
            height: auto;
            min-height: 0;
        }

        main>:is(#services, #about, #process).section>.wrap,
        footer.footer.closing>.wrap {
            display: block;
            height: auto;
        }

        footer.closing .closing__cta.close--type {
            display: flex;
            flex-flow: row wrap;
            align-items: end;
            justify-content: space-between;
            gap: var(--s-5);
            height: auto;
            min-height: 0;
            padding-bottom: 0;
        }

        footer.closing .closing__cta .section-head {
            margin-bottom: 0;
        }

        footer.closing .closing__links {
            margin-top: 72px;
            padding-top: 0;
        }

        @media (min-width: 640px) and (max-width: 1023px) {
            .closing__links .grid> :first-child {
                grid-column: 1 / -1;
            }

            .closing__links .grid>.footer__col {
                grid-column: span 4;
            }
        }

        /* the facts row returns on phones from 375 by 800px; smaller, it would push the photo off the first screen (the footer keeps the address and phone) */
        @media (min-width: 375px) and (max-width: 639px) and (min-height: 800px) {
            .hero .hero-facts {
                display: grid;
                grid-template-columns: auto minmax(0, 1fr);
                gap: var(--s-6);
                margin-top: var(--s-4);
            }
        }

        /* phones and tablets: the kit locks each section to whole screen heights; let it grow with its content
     so nothing spills into the section below */
        @media (max-width: 1023px) {
            main>#portal.section.section,
            main>.hero.hero.hero {
                height: auto;
                min-height: 100svh;
            }

            main>:is(#portal, .hero)>.wrap {
                height: auto;
            }
        }

        /* client portal: the words are one group, centred beside the panel on desktop */
        #portal .portal-text {
            display: flex;
            flex-direction: column;
        }

        @media (min-width: 640px) {
            #portal .portal-points {
                display: grid;
                gap: var(--s-4);
                margin-top: var(--s-6);
            }
        }

        /* plain facts, not links: an icon in front and no row rules */
        #portal .portal-points>li {
            display: flex;
            align-items: center;
            gap: var(--s-3);
            padding: 0;
            border: 0;
        }

        .portal-points__icon {
            flex: none;
            width: 24px;
            height: 24px;
            background: var(--accent);
            -webkit-mask: var(--icon) center / contain no-repeat;
            mask: var(--icon) center / contain no-repeat;
        }

        #portal .portal-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: var(--s-3) var(--s-5);
            margin-top: var(--s-6);
        }

        #portal .portal-actions .link {
            min-height: 44px;
        }

        @media (max-width: 1023px) {
            #portal .portal-text {
                padding-bottom: var(--s-4);
            }
        }

        @media (min-width: 1024px) {
            #portal .portal-text {
                justify-content: center;
            }
        }

        /* the shipment card sits in the middle of the panel, and the panel grows with it */
        #portal .frame {
            height: auto;
            aspect-ratio: auto;
        }

        #portal .frame::before {
            content: none;
        }

        #portal .stage {
            position: relative;
            display: grid;
            place-items: center;
            height: 100%;
            padding: var(--s-6);
        }

        #portal .portal-card {
            position: relative;
            width: 100%;
            max-width: 600px;
        }

        .portal-card__head,
        .portal-card__row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 16px 20px;
        }

        .portal-card__head {
            border-bottom: 1px solid var(--u-line);
        }

        .portal-card__ref {
            font-size: 16px;
            font-weight: 600;
        }

        .portal-card__label {
            font-size: 14px;
            font-weight: 500;
        }

        .portal-card__bill {
            margin-top: 20px;
            border-top: 1px solid var(--u-line);
        }

        .portal-card .ui-files__grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            padding: 0 20px;
        }

        /* a narrow tile wraps a long document name instead of cutting it */
        .portal-card .ui-file {
            height: auto;
            padding: 18px 10px 12px;
        }

        .portal-card .ui-file__name {
            white-space: normal;
            text-wrap: balance;
        }

        .portal-card .portal-track {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            padding: 24px 20px 20px;
            border-bottom: 1px solid var(--u-line);
        }

        .portal-track li {
            position: relative;
            padding-top: 32px;
            color: var(--u-muted);
            font-size: 15px;
            text-align: center;
        }

        .portal-track li::before {
            content: "";
            position: absolute;
            z-index: 1;
            top: 0;
            left: 50%;
            width: 20px;
            height: 20px;
            margin-left: -10px;
            border: 2px solid var(--u-muted);
            border-radius: 50%;
            background: var(--u-bg);
        }

        /* the grey line stays put; the dark one is painted over it */
        .portal-track li+li::after {
            content: "";
            position: absolute;
            top: 9px;
            right: calc(50% + 10px);
            width: calc(100% - 20px);
            height: 2px;
            background: linear-gradient(var(--u-ink), var(--u-ink)) left / 0 100% no-repeat color-mix(in oklab, var(--u-ink) 45%, var(--u-bg));
        }

        .portal-track :is(.is-done, .is-now) {
            color: var(--u-ink);
            font-weight: 600;
        }

        .portal-track .is-done::before {
            border-color: var(--u-ink);
            background: var(--u-ink);
        }

        .portal-track li:is(.is-done, .is-now)+li:is(.is-done, .is-now)::after {
            background-size: 100% 100%;
        }

        .portal-track .is-now::before {
            border: 6px solid var(--u-accent);
        }

        /* how many documents are checked; counts 0 to 6 with the ticks */
        @property --docs {
            syntax: "<integer>";
            inherits: false;
            initial-value: 6;
        }

        .portal-count::before {
            --docs: 6;
            counter-reset: docs var(--docs);
            content: counter(docs);
        }

        /* Unpaid and Paid share one place; Unpaid shows only until the bill is paid in the animation */
        .portal-bill {
            display: grid;
            justify-items: end;
        }

        .portal-bill>* {
            grid-area: 1 / 1;
        }

        .portal-bill__due {
            opacity: 0;
        }

        @media (max-width: 639px) {
            #portal .stage {
                padding: var(--s-4);
            }

            .portal-card__head,
            .portal-card__row {
                padding: 12px 14px;
            }

            .portal-card .portal-track {
                padding: 18px 6px 14px;
            }

            .portal-track li {
                font-size: 13px;
            }

            .portal-card .ui-files__grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                padding: 0 14px;
            }

            .portal-card__bill {
                margin-top: 14px;
            }
        }

        @media (max-width: 359px) {
            .portal-card .portal-track {
                padding-inline: 2px;
            }

            .portal-card .portal-track li {
                font-size: 11px;
                font-weight: 500;
                letter-spacing: -.02em;
            }
        }

        /* the card tells one story, about 2.6s: the documents are checked, the stage moves along, the bill
           is paid, the truck leaves. The script arms it (start state, paused) and plays it in view; with no
           script or reduced motion the card simply shows its finished state. */
        @keyframes portal-pop {
            from {
                opacity: 0;
                transform: scale(.4);
            }
        }

        @keyframes portal-line {
            from {
                background-size: 0 100%;
            }
        }

        @keyframes portal-dot {
            from {
                border: 2px solid var(--u-muted);
                background: var(--u-bg);
            }
        }

        @keyframes portal-count {
            from {
                --docs: 0;
            }
        }

        @keyframes portal-due {
            from {
                opacity: 1;
            }
        }

        @keyframes portal-word {
            from {
                color: var(--u-muted);
            }
        }

        @media (prefers-reduced-motion: no-preference) {
            .portal-card.is-armed :is(.ui-file__check, .ui-chip) {
                animation: portal-pop 360ms var(--ease) var(--at, 0ms) backwards paused;
            }

            .portal-card.is-armed .portal-bill__due {
                animation: portal-due 160ms ease-out var(--at, 0ms) backwards paused;
            }

            .portal-card.is-armed .portal-count::before {
                animation: portal-count 840ms linear 260ms backwards paused;
            }

            .portal-card.is-armed .portal-track :is(.is-done, .is-now) {
                animation: portal-word 240ms ease-out var(--at, 0ms) backwards paused;
            }

            .portal-card.is-armed .portal-track :is(.is-done, .is-now)::before {
                animation: portal-dot 240ms ease-out var(--at, 0ms) backwards paused;
            }

            .portal-card.is-armed .portal-track li:is(.is-done, .is-now)+li:is(.is-done, .is-now)::after {
                animation: portal-line 320ms ease-in-out calc(var(--at, 0ms) - 300ms) backwards paused;
            }

            .portal-card.is-armed.is-playing :is(.ui-file__check, .ui-chip, .portal-track li),
            .portal-card.is-armed.is-playing :is(.portal-track li, .portal-count)::before,
            .portal-card.is-armed.is-playing .portal-track li:is(.is-done, .is-now)+li:is(.is-done, .is-now)::after {
                animation-play-state: running;
            }
        }

        @media (max-width: 1023px) {
            .footer__col a {
                display: inline-flex;
                align-items: center;
                min-height: 44px;
            }

            .footer__col li+li {
                margin-top: 0;
            }
        }

        html {
            scrollbar-color: color-mix(in oklab, var(--p-ink) 32%, transparent) transparent;
        }

        /* ---------------------------------------------------------------- the route
     one shipment from the port to the door. The container stands at the end of the line; the script arms
     the route (start state, paused) and loops it while it is on screen (about 5s a run, then a rest);
     on phones the first run plays each part when its step is in view. With no script or with reduced
     motion the finished route simply shows. */
        .route {
            --box-w: 76px;
            --box-h: 36px;
            --p1: 33.333cqw;
            --p2: 66.666cqw;
            --p3: calc(100cqw - var(--box-w));
            position: relative;
        }

        .route__head {
            display: flex;
            align-items: baseline;
            gap: var(--s-4);
            margin-bottom: var(--s-6);
            font-size: 18px;
        }

        .route__ref {
            font-weight: 600;
        }

        .route__status {
            display: grid;
            color: var(--accent);
            font-weight: 500;
        }

        .route__status>* {
            grid-area: 1 / 1;
            opacity: 0;
        }

        .route__status>:last-child {
            opacity: 1;
        }

        /* the loop runs longer than 5s, so it can be paused (WCAG 2.2.2) */
        .route__pause {
            display: none;
            place-items: center;
            align-self: center;
            width: 44px;
            height: 44px;
            margin: -10px 0 -10px auto;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: transparent;
            color: var(--ink);
            cursor: pointer;
        }

        .route__pause:hover {
            background: color-mix(in oklab, var(--ink) 10%, transparent);
        }

        .route__pause svg {
            width: 18px;
            height: 18px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .route__pause-play,
        .route__pause.is-paused .route__pause-bars {
            display: none;
        }

        .route__pause.is-paused .route__pause-play {
            display: inline;
            fill: currentColor;
        }

        .route__rail {
            position: relative;
            height: calc(var(--box-h) + 3px);
            container-type: size;
        }

        .route__line {
            position: absolute;
            inset: auto 0 0;
            height: 3px;
            background: color-mix(in oklab, var(--ink) 24%, transparent);
        }

        .route__line::after {
            content: "";
            position: absolute;
            inset: 0;
            background: var(--ink);
            transform-origin: 0 0;
        }

        /* a side view of a container: ribs, a frame, two corner posts */
        .route__box {
            position: absolute;
            left: 0;
            bottom: 3px;
            width: var(--box-w);
            height: var(--box-h);
            border: 2px solid var(--ink);
            border-radius: 2px;
            background: repeating-linear-gradient(90deg, var(--accent) 0 5px, color-mix(in oklab, var(--accent) 72%, var(--ink)) 5px 8px);
            transform: translateX(var(--p3));
        }

        .route__stops {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            position: relative;
            margin: 12px 0 var(--s-6);
            padding: 0;
            list-style: none;
            font-weight: 500;
        }

        .route__stops li {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .route__stops li:last-child {
            position: absolute;
            right: 0;
        }

        .route__stops i {
            width: 22px;
            height: 22px;
            background: currentColor;
            -webkit-mask: var(--icon) center / contain no-repeat;
            mask: var(--icon) center / contain no-repeat;
        }

        .route__steps {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .route__steps>li {
            padding-right: var(--s-6);
        }

        .route__steps h3 {
            font-size: 22px;
            line-height: 1.3;
        }

        .route__steps p {
            margin-top: var(--s-2);
        }

        .route__log {
            display: grid;
            gap: 10px;
            margin: var(--s-5) 0 0;
            padding: 0;
            list-style: none;
        }

        .route__log li {
            position: relative;
            padding-left: 30px;
            line-height: 20px;
        }

        .route__log li::before {
            content: "";
            position: absolute;
            left: 0;
            top: 1px;
            width: 18px;
            height: 18px;
            border: 1.5px solid var(--muted);
            border-radius: 50%;
        }

        .route__log svg {
            position: absolute;
            left: 0;
            top: 1px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: var(--ink);
            color: var(--bg);
        }

        /* phones and tablets: the same route runs down the left side; equal rows keep the stops on the steps */
        @media (max-width: 1023px) {
            .route {
                --box-w: 28px;
                --box-h: 44px;
                --p1: 33.333cqh;
                --p2: 66.666cqh;
                --p3: calc(100cqh - var(--box-h));
            }

            /* the number and status stay in view while the steps scroll by */
            .route__head {
                position: sticky;
                z-index: 1;
                top: var(--nav-h);
                margin-bottom: var(--s-4);
                padding-block: 12px;
                background: var(--p-surface);
            }

            .route__body {
                position: relative;
                padding-left: 56px;
            }

            .route__rail {
                position: absolute;
                inset: 0 auto 0 0;
                width: calc(var(--box-w) + 3px);
                height: auto;
            }

            .route__line {
                inset: 0 auto 0 0;
                width: 3px;
                height: auto;
            }

            .route__box {
                left: 3px;
                top: 0;
                bottom: auto;
                background: repeating-linear-gradient(0deg, var(--accent) 0 5px, color-mix(in oklab, var(--accent) 72%, var(--ink)) 5px 8px);
                transform: translateY(var(--p3));
            }

            .route__stops {
                display: none;
            }

            .route__steps {
                grid-template-columns: minmax(0, 1fr);
                grid-auto-rows: 1fr;
            }

            .route__steps>li {
                padding: 0 0 var(--s-6);
            }
        }

        /* ---------------------------------------------------------------- motion
     words appear one after another, slowly, as if being written, and pictures fade in with them: on load in the
     hero, and in each section as it is reached. The portal card and the route also tell their story.
     window.appear (below the hero) splits the text and puts it back plain when done. */
        .gen-word,
        .gen-block {
            animation: gen-in 1100ms var(--ease) calc(var(--wait, 0ms) + var(--i, 0) * var(--step, 0ms)) both paused;
        }

        span.gen-word {
            display: inline-block;
        }

        .gen-block {
            --rise: 20px;
            animation-duration: 1700ms;
        }

        .gen-text.gen-go .gen-word,
        .gen-block.gen-go {
            animation-play-state: running;
        }

        @keyframes gen-in {
            from {
                opacity: 0;
                transform: translateY(var(--rise, .4em));
            }
        }

        @media print {

            .gen-word,
            .gen-block {
                animation: none;
            }
        }
        @keyframes row-rule {
            from {
                transform: scaleX(0);
            }
        }

        @keyframes route-x {
            0%, 18% { transform: translateX(0); }
            34%, 60% { transform: translateX(var(--p1)); }
            72%, 80% { transform: translateX(var(--p2)); }
            98%, 100% { transform: translateX(var(--p3)); }
        }

        @keyframes route-y {
            0%, 18% { transform: translateY(0); }
            34%, 60% { transform: translateY(var(--p1)); }
            72%, 80% { transform: translateY(var(--p2)); }
            98%, 100% { transform: translateY(var(--p3)); }
        }

        @keyframes route-line-x {
            0%, 18% { transform: scaleX(0); }
            34%, 60% { transform: scaleX(.3333); }
            72%, 80% { transform: scaleX(.6667); }
            98%, 100% { transform: scaleX(1); }
        }

        @keyframes route-line-y {
            0%, 18% { transform: scaleY(0); }
            34%, 60% { transform: scaleY(.3333); }
            72%, 80% { transform: scaleY(.6667); }
            98%, 100% { transform: scaleY(1); }
        }

        @keyframes route-word {
            from { opacity: 1; }
            to { opacity: 1; }
        }

        @keyframes route-wait {
            from { opacity: 0; }
            to { opacity: 0; }
        }

        @media (prefers-reduced-motion: no-preference) {
            /* services: each rule draws in once, as its row is reached */
            #services .rows>li.is-armed::after,
            #services .rows>li.is-armed:first-child::before {
                animation: row-rule 700ms var(--ease) var(--wait, 0ms) both paused;
            }

            #services .rows>li.is-armed.is-playing::after,
            #services .rows>li.is-armed.is-playing:first-child::before {
                animation-play-state: running;
            }

            .route.is-armed .route__pause {
                display: grid;
            }

            /* between two runs the finished route fades out and the empty one fades in */
            .route :is(.route__rail, .route__status, .route__log svg) {
                transition: opacity 350ms;
            }

            .route.is-resetting :is(.route__rail, .route__status, .route__log svg) {
                opacity: 0;
            }

            .route.is-armed .route__box {
                animation: route-x 5000ms cubic-bezier(.65, 0, .35, 1) both paused;
            }

            .route.is-armed .route__line::after {
                animation: route-line-x 5000ms cubic-bezier(.65, 0, .35, 1) both paused;
            }

            .route.is-armed .route__log svg {
                animation: portal-pop 300ms var(--ease) var(--at, 0ms) backwards paused;
            }

            /* each word shows for its own stretch of the route; Delivered waits until the end */
            .route.is-armed .route__status>* {
                animation: route-word var(--for, 0ms) linear var(--at, 0ms) paused;
            }

            .route.is-armed .route__status>:last-child {
                animation: route-wait 4900ms linear paused;
            }

            @media (max-width: 1023px) {
                .route.is-armed .route__box {
                    animation-name: route-y;
                }

                .route.is-armed .route__line::after {
                    animation-name: route-line-y;
                }
            }

            .route.is-armed.is-playing :is(.route__box, .route__log svg, .route__status>*),
            .route.is-armed.is-playing .route__line::after {
                animation-play-state: running;
            }
        }

        @media (max-width: 400px) {
            .nav--split .nav__actions .btn { padding-inline: 10px; font-size: 13px; }
            .nav--split .nav__logo { font-size: 0; gap: 0; }
            .nav--split { column-gap: 8px; }
        }
    </style>
</head>

<body>
    <!-- type: service (customs brokerage and trucking; site-kind other; photographs from the client's company profile)
     deal: hero split, nav nav-split, close close-type, footer footer-columns, rhythm surface-pairs, buttons tonal,
     mark: the client's logo, palette: brand (stone ground, charcoal ink, the logo's blue), type source-serif
     pictures: the profile's photographs (hero, about), the client portal card and the shipment route (live HTML); no loops -->
    <a class="skip-link" href="#top">Skip to content</a>
    <header class="nav nav--split">
        <div class="wrap nav__bar">
            <nav class="nav__links" aria-label="Main">
                <div class="nav__item"><a class="nav__link" href="#services">Services</a></div>
                <div class="nav__item"><a class="nav__link" href="#about">About</a></div>
                <div class="nav__item"><a class="nav__link" href="#portal">Portal</a></div>
                <div class="nav__item"><a class="nav__link" href="#process">Process</a></div>
            </nav>
            <a class="nav__logo" href="#top"><img src="{{ asset('assets/images/astra-logo-64.png') }}" alt="" width="32"
                    height="32">Astra Cargo</a>
            <div class="nav__actions">
                <a class="btn btn--primary" href="{{ $trackUrl }}">{{ $mainAction }}</a>
            </div>
            <button class="nav__toggle" type="button" aria-expanded="false" aria-label="Menu">
                <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true">
                    <path d="M2 5h14M2 13h14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
                </svg>
            </button>
        </div>
    </header>

    <main id="top" tabindex="-1">
        <section class="hero hero--split" aria-labelledby="hero-h">
            <div class="wrap">
                <div class="hero-text grid hero__grid">
                    <div class="hero__text span-6">
                        <h1 id="hero-h">Customs broker and trucking in Imus, Cavite</h1>
                        <p class="hero__lead">We clear your imports and exports through customs, prepare the documents, pay the duties and
                            truck the cargo to your door. You follow each step online.</p>
                        <div class="btn-row">
                            @auth
                                <a class="btn btn--primary" href="{{ $trackUrl }}">{{ $mainAction }}</a>
                                <a class="btn btn--secondary" href="#services">See our services</a>
                            @else
                                <a class="btn btn--primary" href="tel:+639156266265">Call 0915 626 6265</a>
                                <a class="btn btn--secondary" href="{{ $trackUrl }}">{{ $mainAction }}</a>
                            @endauth
                        </div>
                        <dl class="hero-facts">
                            <div>
                                <dt>Founded</dt>
                                <dd>2023</dd>
                            </div>
                            <div>
                                <dt>Office</dt>
                                <dd>Buhay na Tubig, Imus</dd>
                            </div>
                        </dl>
                    </div>
                    <div class="hero-visual frame frame--photo span-6 start-7">
                        <img class="frame__img" src="{{ asset('assets/images/landing/ship-aerial.webp') }}"
                            srcset="{{ asset('assets/images/landing/ship-aerial-800.webp') }} 800w, {{ asset('assets/images/landing/ship-aerial-1120.webp') }} 1120w, {{ asset('assets/images/landing/ship-aerial.webp') }} 1400w"
                            sizes="(max-width: 1023px) 100vw, 1000px"
                            alt="A container ship at sea, seen from above" width="1400" height="932" fetchpriority="high"
                            data-source="client" data-subject="container ship">
                    </div>
                </div>
            </div>
        </section>

        <script>
            /* text: each word waits its turn; anything else (pictures, buttons, facts) appears as one piece.
               Here, right after the hero, so the hero is ready before it is first painted. */
            window.appear = function (el, asBlock) {
                if (matchMedia('(prefers-reduced-motion: reduce)').matches) return false;
                if (asBlock) {
                    el.classList.add('gen-block');
                    el.addEventListener('animationend', function done(e) {
                        if (e.target !== el || e.animationName !== 'gen-in') return;
                        el.removeEventListener('animationend', done);
                        el.classList.remove('gen-block', 'gen-go');
                    });
                    return true;
                }
                var texts = [], words = [], runs = [], walk = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
                while (walk.nextNode()) texts.push(walk.currentNode);
                texts.forEach(function (node) {
                    if (!node.textContent.trim()) return;
                    var link = node.parentElement.closest('.link, .btn');
                    if (link) { // a link or button appears whole, with its rule, arrow or ground
                        link.classList.add('gen-word');
                        link.style.setProperty('--i', words.push(link) - 1);
                        return;
                    }
                    var parts = document.createDocumentFragment();
                    node.textContent.split(/(\s+)/).forEach(function (part) {
                        if (!part.trim()) return parts.append(part);
                        var word = document.createElement('span');
                        word.className = 'gen-word';
                        word.textContent = part;
                        word.style.setProperty('--i', words.push(word) - 1);
                        parts.append(word);
                    });
                    if (/flex|grid/.test(getComputedStyle(node.parentElement).display)) { // keeps the spaces between words
                        var run = document.createElement('span');
                        run.append(parts);
                        runs.push(run);
                        parts = run;
                    }
                    node.replaceWith(parts);
                });
                if (!words.length) return false;
                el.style.setProperty('--step', Math.min(150, 2200 / words.length) + 'ms'); // long text does not take longer
                el.classList.add('gen-text');
                words[words.length - 1].addEventListener('animationend', function () {
                    words.forEach(function (word) {
                        if (word.matches('.link, .btn')) word.classList.remove('gen-word');
                        else word.replaceWith(word.textContent);
                    });
                    runs.forEach(function (run) { run.replaceWith(run.textContent); });
                    el.normalize();
                    el.classList.remove('gen-text', 'gen-go');
                });
                return true;
            };
            [['.nav__links', 0], ['.nav__bar > .nav__logo', 300], ['.nav__actions', 500], ['.hero h1', 0], ['.hero-visual', 200, true], ['.hero__lead', 500], ['.hero .btn-row', 900], ['.hero-facts', 1200]].forEach(function (it) {
                var el = document.querySelector(it[0]);
                if (!el || !window.appear(el, it[2])) return;
                el.style.setProperty('--wait', it[1] + 'ms');
                el.classList.add('gen-go');
            });
        </script>

        <section class="section" id="services" aria-labelledby="services-h">
            <div class="wrap">
                <div class="section-head">
                    <h2 id="services-h">Customs clearance and trucking, from the port to your door</h2>
                </div>
                <ul class="rows">
                    <li><span class="rows__name">Customs clearance</span>
                        <p>Every customs formality for your import or export, handled for you.</p>
                    </li>
                    <li><span class="rows__name">Tariff classification</span>
                        <p>Your goods classified correctly, so you pay the right duties and taxes.</p>
                    </li>
                    <li><span class="rows__name">Import and export documents</span>
                        <p>Bills of lading, invoices and certificates of origin, filed.</p>
                    </li>
                    <li><span class="rows__name">Duties and taxes</span>
                        <p>Duty and VAT payments handled, with advice on lowering them.</p>
                    </li>
                    <li><span class="rows__name">Compliance and trade agreements</span>
                        <p>The rules explained, and trade agreements used to cut duties.</p>
                    </li>
                    <li><span class="rows__name">Trucking and delivery</span>
                        <p>FCL and LCL, local and long-distance, special cargo.</p>
                    </li>
                </ul>
            </div>
        </section>

        {{-- CLIENT SLOTS. Photo: replace container-truck.webp with a photograph of the team, the office or an
             Astra truck (landscape, 1600px wide or more) and update its alt text. Facts: fill the empty values
             below once the client confirms them; an empty one is not shown on the page. --}}
        @php
            $aboutFacts = array_filter([
                'Registered as' => 'Astra Cargo Impex Solutions OPC',
                'Cargo' => 'Import and export, FCL and LCL',
                'Network' => 'Partner freight forwarders worldwide',
                'Licensed customs broker' => '',
                'PRC license no.' => '',
                'Ports served' => '',
            ]);
        @endphp
        <section class="section" id="about" aria-labelledby="about-h">
            <div class="wrap">
                <div class="section-head">
                    <h2 id="about-h">A customs broker since 2023</h2>
                    <p>We clear imports and exports for businesses, in line with local and international trade law. The
                        entry, the duties and the truck go through one office. <a class="link" href="#contact">Contact our
                            office</a></p>
                </div>
                <div class="about-photo">
                    <img src="{{ asset('assets/images/landing/container-truck.webp') }}"
                        alt="A truck hauling a red shipping container" width="1168" height="779" loading="lazy">
                </div>
                <dl class="about-facts">
                    @foreach ($aboutFacts as $label => $fact)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ $fact }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section class="section ground-surface" id="portal" aria-labelledby="portal-h">
            <div class="wrap">
                <div class="grid">
                    <div class="span-6 portal-text">
                        <div class="section-head">
                            <h2 id="portal-h">Client portal for your shipments</h2>
                        </div>
                        <p class="t-lead">Sign in to see each shipment's stage, the documents we hold and your bills. Upload a missing
                            invoice or packing list and our team reviews it.</p>
                        <ul class="rows portal-points">
                            <li><span class="portal-points__icon" aria-hidden="true"
                                    style="--icon:url('{{ asset('assets/taste/icons/ui-ship.svg') }}')"></span><span
                                    class="rows__name">Stage updates for every shipment</span></li>
                            <li><span class="portal-points__icon" aria-hidden="true"
                                    style="--icon:url('{{ asset('assets/taste/icons/ui-file-text.svg') }}')"></span><span
                                    class="rows__name">Document checklist and uploads</span></li>
                            <li><span class="portal-points__icon" aria-hidden="true"
                                    style="--icon:url('{{ asset('assets/taste/icons/ui-banknote.svg') }}')"></span><span
                                    class="rows__name">Bills and payment records</span></li>
                        </ul>
                        <div class="portal-actions">
                            <a class="btn btn--primary" href="{{ $trackUrl }}">{{ auth()->check() ? $mainAction : 'Sign in to the portal' }}</a>
                            <a class="link" href="#process">See the 3 steps</a>
                        </div>
                    </div>
                    <div class="frame frame--split span-6 start-7" role="img"
                        aria-label="Shipment AST-2026-0018 in the client portal: at the Trucking stage, six documents on file, bill paid">
                        <div class="stage">
                            <div class="ui ui-panel portal-card">
                                <div class="portal-card__head">
                                    <span class="portal-card__ref">AST-2026-0018</span>
                                    <span class="ui-chip ui-chip--accent" style="--at:2300ms">Trucking</span>
                                </div>
                                <ol class="portal-track">
                                    <li class="is-done" style="--at:1200ms">Documents</li>
                                    <li class="is-done" style="--at:1600ms">Customs</li>
                                    <li class="is-now" style="--at:2300ms">Trucking</li>
                                    <li>Delivered</li>
                                </ol>
                                <div class="portal-card__row">
                                    <span class="portal-card__label">Shipping documents</span>
                                    <span class="ui-meta"><span class="portal-count"></span> of 6 on file</span>
                                </div>
                                <ul class="ui-files__grid">
                                    @foreach ([['Bill of lading', 'pdf'], ['Commercial invoice', 'pdf'], ['Packing list', 'xlsx'], ['Import entry', 'pdf'], ['Assessment notice', 'pdf'], ['Duties receipt', 'pdf']] as [$docName, $docIcon])
                                        <li class="ui-file is-done" style="--at:{{ 300 + $loop->index * 140 }}ms">
                                            <span class="ui-file__icon"><img data-icon="{{ $docIcon }}"
                                                    src="{{ asset('assets/taste/icons/'.$docIcon.'.svg') }}" alt=""></span>
                                            <span class="ui-file__name">{{ $docName }}</span>
                                            <span class="ui-file__kind">{{ $docIcon === 'pdf' ? 'PDF' : 'Excel' }}</span>
                                            <span class="ui-file__check"><svg viewBox="0 0 16 16" aria-hidden="true">
                                                    <path d="m4.5 8.2 2.3 2.3 4.7-5" fill="none" stroke="currentColor"
                                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                </svg></span>
                                        </li>
                                    @endforeach
                                </ul>
                                <div class="portal-card__row portal-card__bill">
                                    <span class="portal-card__label">Bill</span>
                                    <span class="portal-bill">
                                        <span class="ui-chip portal-bill__due" style="--at:1900ms">Unpaid</span>
                                        <span class="ui-chip ui-chip--ink" style="--at:1900ms">Paid</span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        @php
            // the same shipment as the portal card above, followed from the port to the door;
            // each log line is [words, when its tick appears in the animation (ms)]
            $routeSteps = [
                ['Send your shipping documents', 'Upload the B/L, invoice and packing list, or send the whole packet for a new shipment.',
                    [['Bill of lading received', 200], ['Invoice accepted', 400], ['Packing list accepted', 600]]],
                ['We clear it with customs', 'We lodge the entry, check the assessment and pay the duties on your behalf.',
                    [['Import entry lodged', 1800], ['Assessment notice checked', 2050], ['Duties and taxes paid', 2300], ['Released from the port', 2550]]],
                ['We truck it to your door', 'A booked truck, a named driver and your receiving contact on the delivery day.',
                    [['Truck booked', 3500], ['Driver assigned', 3700], ['Received at your warehouse', 4900]]],
            ];
            $routeStops = [['Port', 'ship'], ['Customs', 'landmark'], ['Truck', 'truck'], ['Your door', null]];
        @endphp
        <section class="section ground-surface" id="process" aria-labelledby="process-h">
            <div class="wrap">
                <div class="section-head">
                    <h2 id="process-h">One shipment, port to door, in 3 steps</h2>
                </div>
                <div class="route">
                    <div class="route__head">
                        <span class="route__ref" aria-hidden="true">AST-2026-0018</span>
                        <span class="route__status" aria-hidden="true">
                            <span style="--for:1700ms">At the port</span>
                            <span style="--at:1700ms;--for:1900ms">In customs</span>
                            <span style="--at:3600ms;--for:1300ms">On the road</span>
                            <span>Delivered</span>
                        </span>
                        <button class="route__pause" type="button" aria-label="Pause the animation">
                            <svg viewBox="0 0 16 16" aria-hidden="true">
                                <path class="route__pause-bars" d="M4.5 3v10M11.5 3v10" />
                                <path class="route__pause-play" d="M5 3.2v9.6L12.5 8z" />
                            </svg>
                        </button>
                    </div>
                    <div class="route__body">
                        <div class="route__rail" aria-hidden="true">
                            <span class="route__line"></span>
                            <span class="route__box"></span>
                        </div>
                        <ul class="route__stops" aria-hidden="true">
                            @foreach ($routeStops as [$stop, $stopIcon])
                                <li>
                                    @if ($stopIcon)
                                        <i style="--icon:url('{{ asset('assets/taste/icons/ui-'.$stopIcon.'.svg') }}')"></i>
                                    @endif
                                    {{ $stop }}
                                </li>
                            @endforeach
                        </ul>
                        <ol class="route__steps">
                            @foreach ($routeSteps as [$stepTitle, $stepText, $stepLog])
                                <li>
                                    <h3>{{ $loop->iteration }}. {{ $stepTitle }}</h3>
                                    <p>{{ $stepText }}</p>
                                    <ul class="route__log">
                                        @foreach ($stepLog as [$entry, $at])
                                            <li>{{ $entry }}<svg viewBox="0 0 16 16" aria-hidden="true" style="--at:{{ $at }}ms">
                                                    <path d="m4.5 8.2 2.3 2.3 4.7-5" fill="none" stroke="currentColor"
                                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                </svg></li>
                                        @endforeach
                                    </ul>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <footer class="footer closing g2m" id="contact" aria-labelledby="close-h">
        <div class="wrap">
            <div class="closing__cta close--type">
                <div class="section-head">
                    <h2 id="close-h">Track your next shipment online</h2>
                    <p>Clients sign in to follow each step. New here? Call us, or visit the office in Buhay na Tubig, Imus.</p>
                </div>
                <div class="btn-row">
                    <a class="btn btn--primary" href="{{ $trackUrl }}">{{ $mainAction }}</a>
                    <a class="btn btn--secondary" href="tel:+639156266265">Call 0915 626 6265</a>
                </div>
            </div>
            <div class="closing__links">
                <div class="grid">
                    <div class="span-4 stack-4">
                        <a class="nav__logo" href="#top"><img src="{{ asset('assets/images/astra-logo-64.png') }}" alt=""
                                width="32" height="32">Astra Cargo</a>
                        <p class="footer__lede">B39 L12 Hacienda Lajoya, Buhay na Tubig, Imus, Cavite</p>
                    </div>
                    <div class="span-2 footer__col">
                        <h2 class="footer__title">Services</h2>
                        <ul>
                            <li><a href="#services">Customs clearance</a></li>
                            <li><a href="#services">Documents</a></li>
                            <li><a href="#services">Trucking</a></li>
                        </ul>
                    </div>
                    <div class="span-2 footer__col">
                        <h2 class="footer__title">Company</h2>
                        <ul>
                            <li><a href="#about">About us</a></li>
                            <li><a href="#portal">Client portal</a></li>
                            <li><a href="#process">Three steps</a></li>
                        </ul>
                    </div>
                    <div class="span-4 footer__col">
                        <h2 class="footer__title">Contact</h2>
                        <ul>
                            <li><a href="tel:+639156266265">0915 626 6265</a></li>
                            <li><a href="mailto:astracargoacis@gmail.com">astracargoacis@gmail.com</a></li>
                            <li><a href="https://www.openstreetmap.org/search?query=Hacienda%20Lajoya%20Buhay%20na%20Tubig%20Imus%20Cavite"
                                    rel="noopener">Get directions</a></li>
                        </ul>
                    </div>
                </div>
                <div class="footer__legal">
                    <span>&copy; {{ date('Y') }} Astra Cargo Impex Solutions OPC</span>
                    <div class="socials"></div>
                </div>
            </div>
        </div>
    </footer>

    <script type="module" src="{{ asset('assets/taste/system.js') }}?v=3"></script>
    <script type="module" src="{{ asset('assets/taste/motion/motion.js') }}"></script>
    <script type="module" src="{{ asset('assets/taste/layout/layout.js') }}"></script>
    <script>
        /* client portal card: play the shipment story in view, again on each return, and on hover or tap */
        (function () {
            var card = document.querySelector('.portal-card');
            if (!card || !('IntersectionObserver' in window)) return;
            var startedAt = 0;
            function arm() {
                card.classList.remove('is-armed', 'is-playing');
                void card.offsetWidth; // restart the CSS animations from their first frame
                card.classList.add('is-armed');
            }
            function play() {
                card.classList.add('is-playing');
                startedAt = Date.now();
            }
            arm();
            new IntersectionObserver(function (entries) {
                var entry = entries[entries.length - 1];
                if (!entry.isIntersecting) arm();
                else if (entry.intersectionRatio >= 0.35 && !card.classList.contains('is-playing')) play();
            }, { threshold: [0, 0.35] }).observe(card);
            card.addEventListener('pointerenter', function () {
                if (card.classList.contains('is-playing') && Date.now() - startedAt > 3000) { arm(); play(); }
            });
        })();
    </script>
    <script>
        /* the shipment route loops while it is on screen. The first run goes up to the step in view: desktop
           shows all three steps, so it runs straight through; on phones each step plays its part as it is reached */
        (function () {
            if (!('IntersectionObserver' in window)) return;
            var route = document.querySelector('.route');
            if (route) {
                var steps = [].slice.call(route.querySelectorAll('.route__steps > li'));
                var stops = [860, 2950, 5000], rest = 2500; // ms: the container is at rest at each stop
                var limit = 0, timer, visible = false, paused = false;
                var button = route.querySelector('.route__pause');
                route.classList.add('is-armed');
                var rearm = function () {
                    route.classList.remove('is-armed', 'is-playing');
                    void route.offsetWidth; // the CSS animations start again from their first frame
                    route.classList.add('is-armed');
                    route.classList.remove('is-resetting');
                };
                var hold = function () {
                    clearTimeout(timer);
                    route.classList.remove('is-playing');
                    if (route.classList.contains('is-resetting')) rearm(); // stopped between two runs: wait at the port
                };
                var restart = function () {
                    route.classList.add('is-resetting');
                    timer = setTimeout(function () {
                        rearm();
                        advance();
                    }, 380);
                };
                var advance = function () {
                    if (route.classList.contains('is-resetting')) return; // the next run is about to start
                    clearTimeout(timer);
                    var run = route.querySelector('.route__box').getAnimations().filter(function (a) { return /^route-/.test(a.animationName); })[0];
                    if (!run || !limit || !visible || paused) return;
                    var left = limit - (run.currentTime || 0), last = limit === stops[2];
                    if (left > 0) route.classList.add('is-playing');
                    else if (!last) return;
                    timer = setTimeout(last ? restart : hold, Math.max(left, 0) + (last ? rest : 0));
                };
                var seen = new IntersectionObserver(function (entries) {
                    entries.forEach(function (e) {
                        if (e.isIntersecting) limit = Math.max(limit, stops[steps.indexOf(e.target)]);
                    });
                    advance();
                    if (limit === stops[2]) seen.disconnect();
                }, { threshold: 0.5 });
                steps.forEach(function (step) { seen.observe(step); });
                new IntersectionObserver(function (entries) {
                    visible = entries[entries.length - 1].isIntersecting;
                    if (visible) advance(); else hold();
                }).observe(route);
                button.addEventListener('click', function () {
                    paused = !paused;
                    button.classList.toggle('is-paused', paused);
                    button.setAttribute('aria-label', paused ? 'Play the animation' : 'Pause the animation');
                    if (paused) hold(); else advance();
                });
            }
            /* words, pictures and the services rules: once each, when reached */
            var reach = new IntersectionObserver(function (entries) {
                entries.filter(function (e) { return e.isIntersecting; }).forEach(function (e, i) {
                    e.target.style.setProperty('--wait', Math.min(i * 100, 1500) + 'ms');
                    e.target.classList.add(e.target.matches('#services .rows > li') ? 'is-playing' : 'gen-go');
                    reach.unobserve(e.target);
                });
            }, { threshold: 0.25 });
            var blocks = '.about-photo, #portal .frame--split';
            var texts = '.section-head h2, .section-head p, #services .rows__name, #services .rows > li > p, #portal .portal-text h2, #portal .portal-text > p, .route__steps h3, .route__steps li > p, '
                + '.about-facts > div, .portal-points > li, .portal-actions, .portal-card, .route__head, .route__stops > li, .route__log > li, .closing__cta .btn-row, '
                + '.closing__links .nav__logo, .footer__lede, .footer__title, .footer__col li, .footer__legal';
            document.querySelectorAll(blocks + ', ' + texts).forEach(function (el) {
                if (window.appear && window.appear(el, el.matches(blocks))) reach.observe(el);
            });
            document.querySelectorAll('#services .rows > li').forEach(function (el) {
                el.classList.add('is-armed');
                reach.observe(el);
            });
            /* phones: the bar's sign-in button waits while the hero's own is on screen */
            var nav = document.querySelector('.nav'), heroButton = document.querySelector('.hero .btn-row a[href="' + document.querySelector('.nav__actions .btn').getAttribute('href') + '"]');
            if (nav && heroButton) {
                new IntersectionObserver(function (entries) {
                    nav.classList.toggle('is-at-hero', entries[entries.length - 1].isIntersecting);
                }).observe(heroButton);
            }
        })();
    </script>
</body>

</html>
