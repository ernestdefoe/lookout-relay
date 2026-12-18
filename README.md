# Lookout-Relay

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/ernestdefoe/lookout-relay.svg)](https://packagist.org/packages/ernestdefoe/lookout-relay)

A [Flarum 2](https://flarum.org) extension. _One sentence on what it does for a forum._

## What it does

- **Items.** Members keep a list of items on the Items page (`/items`, linked in the sidebar). Each shows its author and when it was added; its owner or an administrator can delete it.
- **Notifications.** Administrators are told when someone adds an item. Each member can turn that off in their notification settings.

## Install

```sh
composer require ernestdefoe/lookout-relay
```

Then enable it in your admin panel under Extensions.

## Update

```sh
composer update ernestdefoe/lookout-relay
php flarum migrate
php flarum cache:clear
```

## Settings

- **Longest item title**: the most characters a title may have (100 by default, up to 200).
- **Permissions**: who may add items (Members by default), on the Permissions page.

<!-- UI kit: delete this section from a generated extension's README once you have read it. -->
## UI kit

Shared pieces, copied into every extension (no dependency): `js/src/common/kit`, `js/src/forum/kit`,
`js/src/admin/kit` and `less/kit`. Each one is built on Flarum 2's own CSS properties, so it fits default
Flarum and any theme, light or dark, and each was measured at 1600px and 390px in the gallery
(`ernestdefoe/ui-kit-gallery`, page `/ui-kit`).

| piece | use it for |
|---|---|
| `Card` | one thing: title (link), meta, actions (a Dropdown is never clipped), body, footer, media |
| `Grid` | columns that fold to one on a phone (`min="260px"`) |
| `Pill` | a status or filter: `tone` neutral/primary/success/warning/danger/muted, `onclick` + `active` |
| `EmptyState` | an empty list: icon, title, text, action |
| `Stat`, `StatRow` | numbers with labels; the row scrolls sideways on a phone |
| `Meter` | a labelled progress bar (role=progressbar) |
| `List`, `ListRow` | avatar + title (ellipsis) + meta + actions |
| `Toolbar` | filters that scroll on a phone; put Dropdowns in `end`, never inside the scroller |
| `Tabs` | views of one page, arrow keys included |
| `FormRow` | label, help, control, error on core's `.Form-group`; group rows with core's `FieldSet` |
| `KitFormModal` | a modal that is a real form: give `fields()` and `save()` |
| `Pin` | instead of `position: sticky` (which never sticks in Flarum): `edge="top"` or `"bottom"` |
| `addComposerChip()` (forum) | an "Add …" chip in both composers, ordered and spaced the way Flarum needs |
| `linkHelpSetting()` (admin) | a setting whose help text carries a link: `.customSetting(linkHelpSetting(() => ({ … })))` |

**TS:** import from the kit folder, e.g. `import Card from '../../common/kit/Card';`. Every piece takes
a `className`. The class prefix comes from `js/src/common/kit/prefix.ts` (this extension's own file).

**LESS:** Flarum compiles every extension's LESS in one parse, so the kit's files hold only mixins and
you import them inside a namespace named after your prefix, then call the ones you use:

```less
#edkit-MyExt {
  @import "kit/base";   // the shared helpers: Pill (and Stat, Toolbar, Tabs…) need it; bin/kit check says when
  @import "kit/card";
  @import "kit/pill";
}
& {
  #edkit-MyExt > .card(MyExt);
  #edkit-MyExt > .pill(MyExt);
}
```

Measured on less.php with 10 extensions carrying the same piece: plain global mixins print every
call 10 times (17,000 bytes for one small piece), the namespace prints it once (1,700 bytes).

**Which pieces an extension carries:** only the ones it uses. A generated repo arrives with all of them;
`bin/kit prune` (first step in CLAUDE.md) keeps what the code imports. To add one, import it and run
`bin/kit sync <template checkout>`: sync resolves the imports, copies those pieces and the pieces they need,
and removes the rest. Unused kit files would read as dead code.

**Rules:**
- Never edit a kit file in an extension. Fix it in the template, prove it in the gallery's screenshot
  matrix (`tools/shots.mjs`), then `bin/kit sync <template checkout>` in the extensions you touch.
  `bin/kit check` fails on a hand edit, a stale `kit.lock`, a dollar sign in a kit file (Forgejo would
  expand it) or a namespace that doesn't match `prefix.ts`.
- Existing extensions adopt the kit when they are next touched, not in a sweep.

## Links

- [Support](https://ernestdefoe.online)
- [Packagist](https://packagist.org/packages/ernestdefoe/lookout-relay)
- [Buy me a coffee](https://buymeacoffee.com/ernestdefoe)
