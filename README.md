# Credera Auto Spa — WordPress Theme

A custom, responsive WordPress theme for a car wash & detailing business in Houston, TX. It combines a marketing homepage with an online **slot-booking system**, **cart & checkout**, **advance payments**, **email notifications**, **customer self-cancellation** and a **post-visit feedback** page, all in a navy-and-white design with no third-party CDNs.

- **Text domain:** `credera`
- **Function / option prefix:** `cs_`
- **Theme version constant:** `CS_THEME_VERSION` (`1.8.0` in `functions.php`)
- **Requires:** WordPress 6.0+, PHP 7.4+
- **License:** GPL v2 or later
- **Author:** Aashhad

---

## Features

### Front-end & design
- One-page homepage: hero, packages, how it works, booking form, location & map
- Animated SVG car-wash scene in the hero (respects `prefers-reduced-motion`)
- Navy/white design system built on CSS custom properties (`:root` tokens)
- Mobile-first responsive layout with slide-in mobile menu, sticky header and a floating "call" button on phones
- Accessibility: skip link, `screen-reader-text`, visible focus rings, ARIA on menu toggle and vehicle switch, reduced-motion support
- System font stack, no external fonts or CDNs

### Booking & commerce
- Package selection with **vehicle-type pricing** (a vehicle switch changes the prices displayed)
- Date picker with **live slot availability** loaded via AJAX (`admin-ajax.php`, nonce-protected)
- Multiple **cars per time slot** with +/- controls, capped by remaining capacity and a daily wash limit
- **Cart** (header cart icon with live count badge, cart page with edit-in-place and remove)
- **Advance / deposit payments** per slot, with selectable payment methods and a "due now vs. balance at the station" summary
- Honeypot field (`.hp-field`) for spam protection on the booking form
- Booking reference shown on success screen with "Book another slot" action

### Content & admin
- Business details (name, tagline, phone, email, address, footer text, opening hours) are editable through the **Customizer**
- Editable packages (`inc/packages.php`)
- Primary and footer navigation menus with a built-in fallback menu
- Custom logo support
- Optional sidebar widget area; falls back to a "Book a Wash" call-to-action
- Blog / archive / single / page / 404 templates

### Customer lifecycle
- Order and booking management
- Notification emails and an email log
- Customer-initiated cancellation
- Feedback page with a 1–5 star rating form

---

## File structure

Files marked with ✱ are loaded by `functions.php` but were not part of the material used to write this README; their descriptions are based on their names and how the rest of the theme uses them.

```
credera/
├── style.css               # Theme header + the entire stylesheet
├── functions.php           # Bootstrap: constants, includes, theme support, assets
├── header.php              # Top bar, sticky header, nav, cart link, opens <main>
├── footer.php              # Closes <main>, footer columns, call button, wp_footer()
├── front-page.php          # Homepage, assembled from template parts
├── index.php               # Blog / archive / search fallback
├── taxonomy.php            # Reuses index.php for taxonomy archives
├── single.php              # Single post
├── page.php                # Default page (page hero + narrow content)
├── sidebar.php             # Widgets, or booking CTA when empty
├── 404.php                 # "Wrong turn" page with Home / Book buttons
├── assets/
│   └── js/main.js ✱        # Booking UI, slots, cart, mobile nav
├── inc/ ✱
│   ├── security.php        # Security hardening
│   ├── helpers.php         # cs_opt(), cs_icon(), cs_anchor(), cs_phone_href(), cs_hours_lines(), ...
│   ├── customizer.php      # Customizer settings (business info, hours, etc.)
│   ├── packages.php        # Packages and vehicle-type pricing
│   ├── bookings.php        # Slots, capacity, booking creation
│   ├── payments.php        # Payment methods and deposits
│   ├── cart.php            # Cart storage, cart page, cart count/URL
│   ├── orders.php          # Orders created from the cart
│   ├── notifications.php   # Customer / admin emails
│   ├── customer-cancel.php # Self-service cancellation
│   ├── feedback.php        # Post-visit feedback + star rating
│   └── email-log.php       # Log of outgoing emails
├── template-parts/ ✱
│   ├── section-hero.php
│   ├── section-packages.php
│   ├── section-process.php
│   ├── section-booking.php
│   ├── section-location.php
│   └── content.php         # Post/excerpt markup used by index.php and single.php
└── languages/              # Translation files (textdomain: credera)
```

---

## Installation

1. Copy the theme folder into `wp-content/themes/` (the folder name should be `credera`, or any name you prefer).
2. In **Appearance → Themes**, activate **Credera Auto Spa**.
3. Set up menus under **Appearance → Menus** and assign them to **Primary Menu** and **Footer Menu**. If none are assigned, `cs_default_menu` is used.
4. Open **Appearance → Customize** and fill in the business name, tagline, phone, email, address, footer text, opening hours and payment settings.
5. Under **Settings → Reading**, set the homepage to display your latest posts or a static page; `front-page.php` takes over the homepage either way.
6. Add your logo via **Customize → Site Identity** (optional; otherwise the droplet mark + business name is shown).

> The theme expects pages for the cart and feedback features. Check `inc/cart.php` and `inc/feedback.php` for how these pages are created or detected (e.g. the `cs-cart-page` body class used by the cart styles).

---

## Configuration

| What | Where |
|------|-------|
| Business name, tagline, phone, email, address, footer blurb | Customizer (`cs_opt()` keys: `business_name`, `tagline`, `phone`, `email`, `address`, `footer_about`) |
| Opening hours | Customizer, read through `cs_hours_lines()` (first line also shown in the top bar) |
| Packages & prices | `inc/packages.php` / Customizer |
| Vehicle types & price adjustment | `inc/packages.php` |
| Deposit per slot / payment methods | `inc/payments.php` (`cs_deposit_per_slot()`, `cs_pay_methods()`) |
| Daily wash limit & slot capacity | `inc/bookings.php` |
| Menus | Appearance → Menus (`primary`, `footer`) |
| Sidebar | Appearance → Widgets (`sidebar-1`) |

### Design tokens
All colors, radii, shadows, fonts and layout widths live in the `:root` block at the top of `style.css` (`--navy-*`, `--radius*`, `--shadow*`, `--container`, `--header-h`). Re-skinning the theme is mostly a matter of editing these variables.

---

## How it works

### Asset loading
`functions.php` enqueues `style.css` and `assets/js/main.js`. Both use a version string of `CS_THEME_VERSION . '.' . filemtime(...)`, so browsers always fetch fresh files after an edit. No external scripts or fonts are loaded.

### JavaScript ↔ PHP bridge
`wp_localize_script` exposes a `csBooking` object to `main.js` containing:
- `ajaxUrl` — `admin-ajax.php`
- `slotsNonce` — nonce for the `cs_slots` AJAX action
- `deposit` — deposit amount per slot (`0` when no payment methods are enabled)
- `cartUrl` — cart page URL
- `i18n` — every user-facing string used by the booking UI (all translatable)

### Booking flow
1. The visitor picks a **vehicle type** and **package**.
2. Choosing a **date** triggers an AJAX request for available slots.
3. The visitor selects one or more **time slots** and sets the **number of cars** per slot.
4. They enter name, phone and email, then either **Add to Cart** (and optionally book more) or pay the advance.
5. At the **cart**, each item can be edited (date and cars per slot) or removed; the summary shows the total, advance due now and balance due at the station.
6. After payment/confirmation the visitor gets a **booking reference** and a confirmation email; the business receives a notification.

### Template hierarchy
| Request | Template |
|---------|----------|
| Homepage | `front-page.php` |
| Pages | `page.php` |
| Single post | `single.php` |
| Blog, archives, search | `index.php` |
| Taxonomy archives | `taxonomy.php` (includes `index.php`) |
| Not found | `404.php` |

### Helper functions used by templates
`cs_opt()`, `cs_icon()`, `cs_anchor()`, `cs_phone_href()`, `cs_hours_lines()`, `cs_default_menu()`, `cs_cart_count()`, `cs_cart_url()`, `cs_pay_methods()`, `cs_deposit_per_slot()`.

---

## Security notes

- Every template starts with `defined( 'ABSPATH' ) || exit;`
- Output is escaped with `esc_html`, `esc_attr`, `esc_url`, and the few unescaped icon outputs are explicitly marked for PHPCS
- AJAX calls use nonces (`cs_slots`)
- The booking form includes a honeypot field
- A dedicated `inc/security.php` is loaded first, before any other module

---

## Customization tips

- **Change colors:** edit the `--navy-*` variables in `style.css`.
- **Change the hero scene:** the animated car wash is inline SVG styled by the `.wash__*` classes; the whole cycle is a single 12 s animation.
- **Add a homepage section:** create `template-parts/section-yourname.php` and add a `get_template_part()` call to `front-page.php`.
- **Translate:** use the `credera` text domain and place `.po/.mo` files in `languages/`.
- **Child theme:** supported; the theme uses `get_template_directory()`, so a child theme can override templates but should enqueue its own styles.

---

## Browser support

Modern evergreen browsers. The theme uses CSS `:has()`, `clip`, `backdrop-filter` and `inset`; older browsers degrade gracefully (e.g. selected-slot highlighting needs `:has()`).

---

## Known housekeeping items

- `style.css` header says **Version 1.0.0**, while `functions.php` defines `CS_THEME_VERSION` as **1.8.0**. Update the header so the two match.
- `Theme URI` is still the placeholder `https://example.com/`.

---

## Credits

Built by **Aashhad** for Credera Auto Spa, Houston, TX. Licensed under the [GNU GPL v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
