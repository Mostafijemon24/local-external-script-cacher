# UX / UI Specification

WordPress-native, restrained, developer-focused. Uses the admin palette
(`#1d2327`, `#2271b1`), native controls and consistent spacing. No marketing
decoration, gradients or decorative charts.

## Design tokens

- Surface: `#fff` on `#f0f0f1`; border `#c3c4c7`; radius `4px`.
- Accent: `#2271b1` (WordPress primary). Status colors are accessible, never
  color-only (each badge pairs a dot + text label).
- Typography: inherits the WordPress admin font stack; title 23px/600.

## Navigation

Top-level **Script Cacher** with sub-pages: Overview, Asset Scanner, Assets,
Rules & Exclusions, Activity Logs, Settings, Diagnostics.

## Reusable components (`admin/class-ui.php`)

`header`, `badge`, `metric`, `copy_field`, `empty_state`, `compliance_notice`,
`time`, `pagination`, plus `.lesc-card`, `.lesc-kv`, `.lesc-notice`,
`.lesc-inspector` (slide-over), filter/bulk bars.

## Screen states

Every list implements empty, populated and (via JS) loading/error/success
states. The scanner surfaces not-scanned / scanning / completed / partial /
failed states and its limitations.

## Accessibility

- Keyboard: all actions are native `<button>`/`<a>`; inspector closes on Escape
  and overlay click.
- `aria-live="polite"` feedback region; `role="dialog"` + `aria-modal` inspector.
- Visible focus (native WP), semantic headings, labelled controls.
- Status is never color-only. `prefers-reduced-motion` disables transitions.
- Responsive breakpoints at 960px and 600px (metric grid collapses).

## Honesty constraints

No fabricated metrics — every number derives from stored data. No dead controls:
each button maps to a real AJAX/endpoint. Visual features correspond to real
backend capability or a clearly documented disabled/unsupported state.
