# Menus tab: execution plan

**Status:** M0 done (HM-01 spike, 2026-11-25), M1 done (HM-02 to HM-06, 2026-11-25), M2 in progress (HM-07 done 2026-11-25) · **Phase:** 1 (menus and roles first) · **Updated:** 2026-11-25

This is the developer checklist for building the Menus tab in this plugin. The tickets in this file are in Asana. The Atlas plan holds the shared parts: the contract others build on and the open-question owners. Points here match the Atlas plan; keep the two in step:

- Atlas plan: `wicket://atlas/proposals/feature-admin-hub-menus-tab.md`
- Requirements: [Wicket Hub User Stories](https://claude.ai/artifact/VC5DsrnaLyzPDsRLxfBvU6), tab "1. Hub menus"
- Prototype: [Wicket Hub Prototype](https://claude.ai/artifact/5aAV4uuPsVi2r8qowT5N1y), boards "Menus tab" and "Roles tab"

## Scope

| In this build | Story |
|---|---|
| Sidebar grouped by task, Wicket default | 1.1 |
| Rename an item or sub-item | 1.2 |
| Reorder, move between groups, reparent sub-items | 1.3 |
| "Visible to" role chips per item and sub-item | 1.4 |
| Add, rename, reorder and delete groups | 1.5 |
| Advanced page list | 1.7 |
| New plugin pages wait until placed | 1.8 |
| Hub items | 1.9 |
| Preview as a role | 1.10 |
| Save and reset | 1.11 |
| Super-admins from roles and `wp-config.php` | 4.5 |
| Role list fetched from the MDP | 4.1 (part) |
| Menu saved per site | 7.1 |
| Hidden pages blocked by URL | 7.4 |

Not in this build: icons (1.6) and export and import (1.12). The saved data reserves an `icon` field.

## Rules this work must keep

- **Never call `remove_menu_page()`.** It breaks WooCommerce page resolution (`wc-orders`, `wc-admin`). Hidden items stay registered and get a CSS class.
- **Display-only menu changes.** Swap a display copy of `$menu`/`$submenu` in at the `parent_file` filter and restore the originals at `adminmenu`. Leaf slugs are absolute admin URLs; parents use `wicket-hub-top:<key>`. See HM-01 findings.
- **One visibility rule.** The sidebar, the URL block and Preview as all use `MenuAccess::canSee()` (or its JS twin over the same data).
- **No build step.** The JS is vanilla, like the rest of `assets/js/`.
- **Tests live in `./qa`** (wicket-warden), never in this repo.
- **Keep existing settings working:** `wicket_admin_hub_disabled_roles`, `wicket_admin_hub_color_mode` and the user meta keys.
- **Release bot:** don't edit the version, the plugin header or `composer.json` by hand.

## Target file layout

```text
src/
  SuperAdmins.php              # super-admin check: role or WICKET_HUB_SUPER_ADMINS
  RoleCatalog.php              # role list from MDP GET /roles, cached, filterable
  Menu/
    MenuConfig.php             # option read/write, schema, sanitize, reset
    DefaultMenu.php            # the Wicket default (story 1.1)
    MenuKeys.php               # one key per screen (HPOS/legacy aliases)
    MenuSnapshot.php           # $menu/$submenu -> keyed tree
    MenuRenderer.php           # config + snapshot -> $menu/$submenu
    MenuAccess.php             # canSee(), canSeeAdvanced()
    RequestMap.php             # current request -> item key
    AccessGuard.php            # redirect + notice for blocked pages
    MenuRestController.php     # /wicket-admin-hub/v1/menu
  Admin/
    MenusTab.php               # HyperFields tab render + asset enqueue
assets/
  js/menus/
    store.js                   # draft state, dirty flag, undo-free actions
    tree.js                    # menu tree, drag and drop
    editor.js                  # item editor, group settings
    lists.js                   # New pages, Advanced lists, "Move to…"
    live-sidebar.js            # reorders #adminmenu from the draft
    preview.js                 # Preview as, URL try-out
  css/menus-tab.css
```

## Saved data (option `wicket_admin_hub_menu`)

Autoloaded. No option means the Wicket default. Reset deletes the option.

```json
{
  "version": 1,
  "groups": [
    {
      "id": "g1",
      "heading": "Members & orders",
      "show_heading": true,
      "items": [
        {
          "key": "woocommerce",
          "label": "Order Management",
          "hub": false,
          "icon": null,
          "hidden_for": ["wicket_store", "wicket_content", "wicket_content_manager"],
          "children": [
            { "key": "woocommerce|wc-orders", "label": null, "hidden_for": ["wicket_store", "wicket_content", "wicket_content_manager"] }
          ]
        }
      ]
    }
  ],
  "advanced": ["plugins.php", "tools.php"],
  "known": ["index.php", "woocommerce", "plugins.php"]
}
```

- `label: null` keeps the plugin's own (translated) name. An empty label saves as `null` (story 1.2).
- Item key = top-level menu slug. Sub-item key = `parent|slug`. Hub items use `wicket-hub-item-<id>`.
- `hidden_for` lists the role keys whose chip is turned off. Every other role sees the item. See "Roles" for why the menu stores the roles that can't see an item instead of the ones that can.
- Role keys that the MDP no longer lists are kept on save, so a failed or partial MDP fetch never wipes chip settings. The tab marks them "Not in the MDP".
- The group's "Visible to (whole group)" is applied in the UI to every item and sub-item that matches the old group setting. It is not stored separately.

## Roles

**Decision (2026-11-25):** the chips are not a fixed set of five. Roles are fetched from the MDP. There are more than five, and the list differs between environments.

- `RoleCatalog` reads `GET /roles` from the MDP through `wicket_api_client()`. It keeps each unique role name and drops the roles in the base plugin's Ignore Roles option (`wicket_admin_settings_wpcassify_ignore_roles`). Those roles never reach WordPress.
- WP role key = MDP name with spaces turned into underscores, the same rule as the base plugin's login sync (`wicket-wp-base-plugin/includes/integrations/wicket-cas-role-sync.php:92`).
- The list is cached. A failed fetch is not cached, and the last good list (kept in an option) is used instead, so the tab still works when the MDP is down. The `wicket_admin_hub_roles` filter can change the list.
- The tab offers "Refresh roles" to fetch the list again.
- **Store `hidden_for`, not `roles`.** With a list that changes per environment, an allow-list fails closed: a role nobody configured would see nothing. A deny-list lets a new or unconfigured role see every item until a chip is turned off. The item's WP capability still applies. Story 1.8 ("visible to all Hub roles until changed") and 1.9 (new Hub item starts with every role ticked) already work this way.
- **Who the chips filter:** a user with at least one catalog role. Roles that don't come from the MDP's role list (WordPress and WooCommerce built-ins, membership tiers, MDP tags) are not filtered. This depends on open question 1.
- **Creating WP roles and their capabilities stays out of the Hub.** The base plugin's login sync creates a missing role with Subscriber capabilities (`wicket-cas-role-sync.php:91`), and capabilities are set in User Role Editor, as the requirements say.

The prototype's five roles remain the examples the Wicket default uses:

| Prototype chip | Role | Key |
|---|---|---|
| OP | Order Processor | `wicket_orders` |
| SM | Store Manager | `wicket_store` |
| CE | Content Editor | `wicket_content` |
| CM | Content Manager | `wicket_content_manager` |
| SA | Site Admin | `wicket_site_admin` |

## Wicket default menu

`src/Menu/DefaultMenu.php` (HM-05). Every key was checked on the local stack (WordPress 6.9.4, WooCommerce 10.9.4) with every plugin active, in both legacy and HPOS order storage. WP Job Manager, Job Alerts, HFCM and Role Based Pricing were loaded for that request only.

The Roles column comes from the prototype. It is stored as `hidden_for`: the prototype roles not listed are hidden; every other MDP role sees the item. A sub-item has the same chips as its item. On an environment without the five roles, the default is visible to everyone the capabilities allow.

Key rules: a sub-item key is `parent|slug` with its **original** parent. A top-level menu shown as a sub-item (News under Posts, Appearance under Site settings) keeps its top-level key. Keys hold `&`, not `&amp;`. "(own)" means `label: null`: the plugin's own name.

| Group (id) | Item, shown as | Key | Sub-items, shown as: key | Roles |
|---|---|---|---|---|
| `dashboard` (divider only) | Dashboard (own) | `index.php` | none | all |
| `members-orders` "Members & orders" | Order Management | `woocommerce` | Orders: `woocommerce\|wc-orders`; Subscriptions: `woocommerce\|wc-orders--shop_subscription`; Customers: `woocommerce\|wc-admin&path=/customers`; Coupons: `woocommerce-marketing\|edit.php?post_type=shop_coupon` | OP, SA |
| | Memberships | `wicket_member_wp` | Individual Members: `wicket_member_wp\|individual_member_list`; Organization Members: `wicket_member_wp\|org_member_list` | OP, SA |
| | Users (own) | `users.php` | All Users: `users.php\|users.php`; My profile: `users.php\|profile.php` | OP, CE, CM, SA |
| `store` "Store" | Products (own) | `edit.php?post_type=product` | All Products: `edit.php?post_type=product\|edit.php?post_type=product` | OP, SA |
| | Product set-up (Hub item) | `wicket-hub-item-product-setup` | Brands, Categories, Tags: `edit.php?post_type=product\|edit-tags.php?taxonomy=product_{brand,cat,tag}&post_type=product`; Attributes: `edit.php?post_type=product\|product_attributes`; Role Based Pricing: `edit.php?post_type=csp_rules` | SM, SA |
| | Ecommerce Automations | `automatewoo` | none | SM, SA |
| | Ecommerce Analytics | `wc-admin&path=/analytics/overview` | none | OP, SA |
| `events-forms-jobs` "Events, forms & jobs" | Forms (own) | `gf_edit_forms` | Forms: `gf_edit_forms\|gf_edit_forms`; Entries: `gf_edit_forms\|gf_entries` | OP, SM, SA |
| | Events (own) | `edit.php?post_type=tribe_events` | Events, Venues, Organizers: `edit.php?post_type=tribe_events\|edit.php?post_type={tribe_events,tribe_venue,tribe_organizer}` | OP, SM, SA |
| | Tickets (own) | `tec-tickets` | All Tickets: `tec-tickets\|tec-tickets-admin-tickets`; Ticket Fieldsets: `tec-tickets\|edit.php?post_type=ticket-meta-fieldset` | OP, SM, SA |
| | Jobs | `edit.php?post_type=job_listing` | Job listings: `edit.php?post_type=job_listing\|edit.php?post_type=job_listing`; Job Alerts: `edit.php?post_type=job_listing\|edit.php?post_type=job_alert` | OP, SM, SA |
| | Donations (GiveWP) | `edit.php?post_type=give_forms` | Campaigns, Donations, Donors, Reports: `edit.php?post_type=give_forms\|give-{campaigns,payment-history,donors,reports}` | OP, SM, SA |
| `content` "Content" | Account Centre (own) | `edit.php?post_type=my-account` | none | SM, CE, CM, SA |
| | Pages (own) | `edit.php?post_type=page` | All Pages, Add Page: `edit.php?post_type=page\|{edit,post-new}.php?post_type=page` | CE, CM, SA |
| | Posts (own) | `edit.php` | Posts: `edit.php\|edit.php`; News: `edit.php?post_type=news`; Resources: `edit.php?post_type=resources`; Blog: `edit.php?post_type=blog` | CE, CM, SA |
| | Media (own) | `upload.php` | none | CE, CM, SA |
| `configuration` "Configuration" | Membership setup (Hub item) | `wicket-hub-item-membership-setup` | Configs: `wicket_member_wp\|edit.php?post_type=wicket_mship_config`; Tiers: `wicket_member_wp\|edit.php?post_type=wicket_mship_tier` | SA |
| | Site settings (Hub item) | `wicket-hub-item-site-settings` | WooCommerce settings: `woocommerce\|wc-settings`; Wicket settings: `wicket-settings\|wicket-settings`; Wicket Hub: `wicket-settings\|wicket-admin-hub-settings`; Appearance: `themes.php`; Options (ACF): `acf-options-global`; WordPress settings: `options-general.php` | SA |

Advanced page by default: Plugins `plugins.php`, Tools `tools.php`, Comments `edit-comments.php`, ACF `edit.php?post_type=acf-field-group`, HFCM `hfcm-list`, User Role Editor `users.php|users-user-role-editor.php`. The Wicket theme removes the Comments menu (`custom/config.php:175`), so on sites with the theme the Advanced page skips it.

**One key per screen (`MenuKeys::canonical()`).** WooCommerce registers some screens under a different slug depending on site settings. The menu stores the HPOS and Marketing slugs; HM-06 and HM-11 pass each registered key through `canonical()`:

| Registered | Stored |
|---|---|
| `woocommerce\|edit.php?post_type=shop_order` (legacy storage) | `woocommerce\|wc-orders` |
| `woocommerce\|edit.php?post_type=shop_subscription` (legacy storage) | `woocommerce\|wc-orders--shop_subscription` |
| `woocommerce\|edit.php?post_type=shop_coupon` (Marketing feature off) | `woocommerce-marketing\|edit.php?post_type=shop_coupon` |

Notes for later tickets:

- **HM-09, HM-11 (open):** For a user without `manage_woocommerce`, Subscriptions and Coupons register as top-level menus (`show_in_menu` is `true`), and HPOS Orders registers under `admin.php`. Those keys won't match the default for such a user. HM-06 added no aliases for them; add them to `MenuKeys` if a role needs them.
- **HM-06 (done):** In HPOS mode WooCommerce removes the legacy Orders entry at `admin_init`. If both entries are ever present, both map to `woocommerce|wc-orders`; the snapshot keeps the first.
- **HM-10:** The default places the `wicket-settings` sub-items under Site settings but not the Wicket top-level menu itself, so on first run it lands in New pages with its other sub-item (Portus). Marketing is the same: its Coupons sub-item is placed, the menu is not. That follows the first-run decision; revisit if it is noisy.
- **Open question 6:** sub-items the default does not list (for example Memberships > Bundle Configs, Events > Settings, Gravity Forms > Settings) are not in `known[]`.

**First save on an existing site (decided 2026-11-25):** every registered item that the default does not map goes to New pages. It shows at the bottom of the sidebar and in the New pages list until it is placed. Only the default's keys start in `known[]`.

## Tickets

Each ticket below is in Asana, in the BUILD section of [Wicket Web Hub ('Adminify')](https://app.asana.com/1/1138832104141584/project/1217836891562554/list/1217837188198761), with its dependencies set (created 2026-11-25). The **Asana** line links to it. When a ticket gets its WWID (once it's added to a sprint), use the WWID in the branch name (`feature/WWID-<id>-<desc>`). Points follow the Atlas ladder (1, 3, 5, 8; dev + qa + review) and match the Atlas plan. QA means tests in `./qa` (wicket-warden).

**Epic:** Wicket Hub: Menus tab and role-based sidebar (Phase 1) · **Total:** 129 pts

### Ticket index

| ID | Title | Milestone | Points | Depends on |
|---|---|---|---|---|
| HM-01 | Spike: WordPress-native menu rendering and URL mapping | M0 | 7 | none |
| HM-02 | Read Wicket super-admins from wp-config.php | M1 | 5 | none |
| HM-03 | Fetch the role list from the MDP | M1 | 7 | none |
| HM-04 | Store the menu as a versioned site option | M1 | 7 | none |
| HM-05 | Define the Wicket default menu | M1 | 7 | HM-01, HM-04 |
| HM-06 | Snapshot registered admin menus | M1 | 5 | none |
| HM-07 | Render sidebar order, groups, headings and renames | M2 | 7 | HM-01, HM-05, HM-06 |
| HM-08 | Render Hub items and moved sub-items | M2 | 7 | HM-07 |
| HM-09 | Hide items by role and retire the hard-coded sidebar | M2 | 7 | HM-02, HM-03, HM-07 |
| HM-10 | Data-driven Advanced page and New pages | M2 | 5 | HM-09 |
| HM-11 | Map admin requests to menu items | M3 | 5 | HM-01, HM-06 |
| HM-12 | Block hidden pages opened by URL | M3 | 7 | HM-09, HM-11 |
| HM-13 | REST routes to read, save and reset the menu | M4 | 7 | HM-02, HM-03, HM-04 |
| HM-14 | Menus tab shell, tree, Save and Reset | M4 | 7 | HM-13 |
| HM-15 | Item editor | M4 | 7 | HM-14 |
| HM-16 | Group settings, Add group, Add Hub item | M4 | 5 | HM-14 |
| HM-17 | Drag and drop and "Move to…" | M4 | 7 | HM-15, HM-16 |
| HM-18 | Live sidebar follows the draft | M4 | 5 | HM-14 |
| HM-19 | Preview the menu as a role | M5 | 7 | HM-14 |
| HM-20 | Accessibility and performance pass | M6 | 5 | HM-17, HM-19 |
| HM-21 | Update the Atlas package doc | M6 | 3 | HM-13 |

### M0: Renderer spike

#### HM-01 · Spike: WordPress-native menu rendering and URL mapping

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892915579911) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** none
- **Stories:** 1.1, 1.3, 1.4, 1.9, 7.4

Prove that the prototype's sidebar can be built inside WordPress's own `#adminmenu` without `remove_menu_page()`. Time-boxed to two days. The output is a short findings note in the Atlas plan, not production code.

**Done 2026-11-25.** Findings: Atlas plan, section "M0 findings", and the quirk `wicket://atlas/quirks/wp-admin-menu-display-vs-resolution.md`. No change of approach. Heading entry chosen over separator. New open question 12 (HPOS order edit).

**Acceptance criteria**
- [x] Group headings render inside `#adminmenu`, survive the collapsed sidebar, and are read by a screen reader. The approach (separator entry with a class, or a heading entry) is chosen.
- [x] A sub-item moved under another parent (for example Brands under a Hub item) opens the right screen and keeps the right item highlighted (`parent_file`, `submenu_file`).
- [x] A top-level CPT menu (News) works as a sub-item of Posts.
- [x] It is confirmed whether `$submenu[][4]` takes a CSS class in WP 6.6+.
- [x] A rename keeps count badges (`awaiting-mod`, `update-plugins`).
- [x] A request for a menu URL (including query arguments such as `admin.php?page=…`, `edit.php?post_type=…`, `wc-admin&path=…`) maps to its item key. Screens that are not menu URLs, such as `post.php`, are not mapped and are not blocked.
- [x] Findings and any change of approach are written into the Atlas plan.

### M1: Foundations (no visible change)

#### HM-02 · Read Wicket super-admins from wp-config.php

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892751112016) · **Points:** dev 3 + qa 1 + review 1 = **5** · **Depends on:** none
- **Stories:** 4.5, 7.1
- **Files:** `src/SuperAdmins.php`

**Done 2026-11-25.** `src/SuperAdmins.php`; tests in `./qa/tests/Unit/AdminHub/SuperAdminsTest.php`. Not wired into the bootstrap yet; HM-09 and HM-13 call it.

**Decision (2026-11-25, Alex): roles count too.** A user is a super-admin when they hold the WP role `super_admin` or `administrator` (`SuperAdmins::ROLES`), **or** their email is in `WICKET_HUB_SUPER_ADMINS`. The base plugin copies MDP roles to WordPress at CAS login, so MDP `super_admin` and `administrator` arrive as WP roles of the same name. The constant stays for Wicket staff on local, staging and test sites without an MDP role. Consequences:

- Every WP `administrator` can configure the menu, including local admin accounts that never came from the MDP.
- Super-admins see every item, so `super_admin` and `administrator` chips have no effect in the sidebar (HM-09, HM-03 chip list).
- A role listed in the base plugin's Ignore Roles option never reaches WordPress, so it can't grant super-admin.
- The role sync only adds roles at login. A role removed in the MDP stays on the WP user until someone removes it.

The parsed constant is memoized; each check is a role intersect plus a set lookup. Non-string entries and a constant that is neither a string nor an array count as empty.

```php
define('WICKET_HUB_SUPER_ADMINS', 'a@wicket.io, b@wicket.io');
// or
define('WICKET_HUB_SUPER_ADMINS', ['a@wicket.io', 'b@wicket.io']);
```

**Acceptance criteria**
- [x] `SuperAdmins::isSuperAdmin(WP_User)` returns true when the user holds the `super_admin` or `administrator` role, or the user's email is in `WICKET_HUB_SUPER_ADMINS`.
- [x] The constant accepts a comma-separated string or an array. Matching ignores case and surrounding spaces.
- [x] No constant, or an empty one, means only role holders are super-admins.
- [x] Nothing saves or edits the list; no screen offers it.
- [x] Result is memoized per request.
- [x] QA: unit tests for missing, single, list, case and whitespace, and for the two roles.

#### HM-03 · Fetch the role list from the MDP

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892750995659) · **Points:** dev 3 + qa 3 + review 1 = **7** · **Depends on:** none · **Needs:** open question 10
- **Stories:** 1.4, 4.1
- **Files:** `src/RoleCatalog.php`

Roles differ between environments and there are more than five, so the chips come from the MDP, not from code. See "Roles".

**Done 2026-11-25.** `src/RoleCatalog.php`; tests in `./qa/tests/Unit/AdminHub/RoleCatalogTest.php`. Not wired into the bootstrap yet; HM-09, HM-13 and HM-14 call it. Built on the proposed answer to open question 10: every unique name, organization-scoped roles included. A site can drop roles with the filter.

- `RoleCatalog::cached()` returns the list from the last good fetch and never calls the MDP. HM-09 (`MenuAccess`) uses it on every admin page load.
- `RoleCatalog::load(bool $refresh = false)` is for the Menus tab and REST (HM-13). It fetches when the list is missing, older than `CACHE_TTL` (1 day), or `$refresh` is true. It returns `{roles, fetched_at, fetch_failed}`.
- Each role is `{key, name, super_admin}`. `super_admin` is true for the `SuperAdmins::ROLES` keys: those chips have no effect (HM-02), so the tab can show them locked.
- The autoloaded option `wicket_admin_hub_role_catalog` stores `{names, fetched_at}`: the unique MDP names and when they were fetched. It is both the cache and the last good list. A failed or partial fetch (any page fails) never overwrites it and is not cached, so the next load tries again.
- Ignore Roles, the key rule and the `wicket_admin_hub_roles` filter run when the list is read, so changing Ignore Roles needs no refetch. The filter gets and returns `list<{key, name}>`. Entries with no key, and duplicate keys, are dropped after the filter.
- Key rule: spaces become underscores, nothing else, the same as the login sync. Keys are case-sensitive, so `member` and `Member` are two roles.
- Pagination: `/roles?page[number]=N&page[size]=100` until `meta.page.total_pages`, capped at 100 pages.

**Acceptance criteria**
- [x] `RoleCatalog` reads `GET /roles` through `wicket_api_client()`, following every page of results.
- [x] It keeps each unique role name and drops roles listed in the base plugin's Ignore Roles option.
- [x] Each role gets its WP key with the login sync's rule: spaces become underscores.
- [x] The list is cached. A failed fetch is not cached; the last good list, kept in an option, is used instead.
- [x] No MDP call happens on a normal admin page load. Only the Menus tab and "Refresh roles" fetch.
- [x] The list is filterable with `wicket_admin_hub_roles`.
- [x] The Hub creates no WP roles and changes no capabilities.
- [x] QA: pagination, de-duplication, Ignore Roles, key mapping, failed fetch keeps the last good list.

#### HM-04 · Store the menu as a versioned site option

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892909858285) · **Points:** dev 3 + qa 3 + review 1 = **7** · **Depends on:** none
- **Stories:** 1.11, 7.1
- **Files:** `src/Menu/MenuConfig.php`

**Done 2026-11-25.** `src/Menu/MenuConfig.php`, plus a placeholder `src/Menu/DefaultMenu.php` (empty menu in the saved shape) that HM-05 fills; tests in `./qa/tests/Unit/AdminHub/MenuConfigTest.php`. Not wired into the bootstrap yet; HM-07 and HM-13 call it.

- `MenuConfig::get()` returns the saved menu, sanitized, or `DefaultMenu::get()` when there is no option. It is memoized for the request and cleared by `save()` and `reset()`.
- A stored menu whose `version` is not `1` (or a non-array option) reads as the default and is left in place. A later schema version adds its migration in `get()`.
- `MenuConfig::save($menu)` sanitizes the whole menu, writes it with autoload on, and returns what was stored. `version` is always set to `1`. Input that is not an array saves an empty menu; HM-13 rejects bad payloads before it gets here.
- `MenuConfig::reset()` deletes the option. `MenuConfig::isSaved()` tells the tab and REST whether the site uses the default.
- `MenuConfig::sanitize($menu)` is public so HM-13 can show what a save would store.
- Sanitizing rules:
  - Labels, headings and `icon` go through `sanitize_text_field()`. An empty result, or a non-string, is `null` (headings: `''`).
  - Group ids go through `sanitize_key()`. A group with no usable id is dropped with its items.
  - Item, sub-item, role, `advanced` and `known` keys are kept as written, only trimmed: menu slugs hold `.`, `?`, `=`, `&`, and role keys are case-sensitive. A key that is empty or holds control characters is dropped. Key normalization (HTML entities, the `return` argument; M0 finding 8) is the caller's job (HM-06, HM-11).
  - An item or sub-item key used twice anywhere in the menu keeps its first entry. Duplicate group ids and duplicate list entries are dropped too.
  - Sub-items are one level deep: a sub-item's `children` are not stored.
  - `hub` is true only for boolean `true`; `show_heading` is false only for boolean `false`.
  - `hidden_for` is never checked against `RoleCatalog`, so a role key the MDP no longer lists survives.

**Acceptance criteria**
- [x] The menu is stored in the autoloaded option `wicket_admin_hub_menu` with `version: 1` (schema in "Saved data" above).
- [x] No option returns the Wicket default from `DefaultMenu`.
- [x] Reset deletes the option.
- [x] Role chips are stored as `hidden_for` (the roles that can't see the item).
- [x] Saving sanitizes labels, drops malformed entries, and stores an empty label as `null`.
- [x] Role keys the MDP no longer lists are kept, not dropped.
- [x] The `icon` field is accepted and kept but not used.
- [x] QA: sanitizing cases, malformed entries dropped, unlisted role keys kept, empty label, reset.

#### HM-05 · Define the Wicket default menu

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892915594734) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** HM-01, HM-04
- **Stories:** 1.1, 1.7, 1.9
- **Files:** `src/Menu/DefaultMenu.php`, `src/Menu/MenuKeys.php`

**Done 2026-11-25.** `src/Menu/DefaultMenu.php` and `src/Menu/MenuKeys.php`; tests in `./qa/tests/Unit/AdminHub/DefaultMenuTest.php`. `MenuConfigTest` now compares the no-option case with `DefaultMenu::get()` instead of an empty menu. Not wired into the bootstrap yet; HM-06, HM-07 and HM-11 use it. See "Wicket default menu" for the keys and the notes for later tickets.

- Group ids: `dashboard`, `members-orders`, `store`, `events-forms-jobs`, `content`, `configuration`. Dashboard's group has no heading (`show_heading: false`).
- The five prototype role keys and the three Hub item keys are constants on `DefaultMenu`.
- Labels that differ from the plugin's name are translated with `__()`, so `get()` runs after `init`.
- `known[]` is every registered key the default places: non-Hub items, sub-items and the Advanced list.
- Every key was checked live with WP-CLI against the real `$menu`/`$submenu` in both order storage modes. Only `edit-comments.php` was missing: the Wicket theme removes it.

**Acceptance criteria**
- [x] The default matches the "Wicket default menu" table: groups, order, headings, shown-as names and Hub items.
- [x] The prototype's role chips are stored as `hidden_for` on the five prototype keys. Every other role sees every default item.
- [x] Every slug marked **verify** is confirmed on a site with every plugin active.
- [x] The default Advanced list is Plugins, Tools, Comments, ACF, HFCM and User Role Editor.
- [x] Product set-up, Membership setup and Site settings are Hub items.
- [x] HPOS and legacy WooCommerce order screens map to one key.
- [x] QA: the default passes `MenuConfig` sanitizing unchanged.

#### HM-06 · Snapshot registered admin menus

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892969390436) · **Points:** dev 3 + qa 1 + review 1 = **5** · **Depends on:** none
- **Stories:** 1.1, 1.8
- **Files:** `src/Menu/MenuSnapshot.php`, `src/WicketAdminHub.php`

**Done 2026-11-25.** `src/Menu/MenuSnapshot.php`, registered in `WicketAdminHub::plugin_setup()` after `LeanAdmin` (enabled users, wp-admin page loads, not AJAX); tests in `./qa/tests/Unit/AdminHub/MenuSnapshotTest.php`. Checked live with WP-CLI against the local stack's 231 menu entries (legacy order storage).

- `capture()` copies `$menu`/`$submenu` at `admin_menu` `PHP_INT_MAX`, before core prunes them by capability. `tree()` builds on first use, so HM-06 alone costs an array copy and two cheap hooks. `items()` is a flat key => item map; `item($key)` looks one up. `MenuSnapshot::build($menu, $submenu)` is the pure builder.
- Item: `key`, `slug` (as registered, decoded), `title` (HTML with badges, for renames), `name` (plain text without badges, icons or markup), `capability`, `url` (where core links it, relative to wp-admin), `parent` (parent key or null), `source` (`{type: core|plugin|mu-plugin|theme, id}` or null), `children` (top-level only).
- Keys: entities decoded, `return` dropped, then `MenuKeys::canonical()`. A repeated key keeps the first entry. Separators, empty slugs, nameless entries and sub-items of a parent that is not a top-level item are left out.
- URLs follow `_wp_menu_output()`: a parent links to its first sub-item, and that sub-item decides whether plugin pages load under `admin.php` or the parent file (`users.php?page=users-user-role-editor.php`, `edit.php?post_type=product&page=product_attributes`).
- Source: the page callback's file (the last priority-10 callback, because other plugins hook the same page earlier); a `?page=` URL's page; the file that called `register_taxonomy()` then `register_post_type()` (built-ins are core); a wp-admin file is core; a file in the plugins folder is that plugin; a top-level item without one takes its first sub-item's. Folders behind symlinks match by real path.
- Cost on the local stack (Docker on macOS): about 3 ms cold, 1.3 ms warm per build, mostly `stat` calls; filesystem checks and lookups are memoized per request. HM-20 can measure it on Linux.

**Acceptance criteria**
- [x] At `admin_menu` priority `PHP_INT_MAX`, `$menu` and `$submenu` are read into a keyed tree: key, title, capability, URL, parent, source plugin.
- [x] Keys follow the rules in "Saved data" (top-level slug; `parent|slug` for sub-items).
- [x] The snapshot runs after `LeanAdmin::promote_wc_subscriptions()`. (HM-07 retired that method; the snapshot still registers after LeanAdmin.)
- [x] No change to what users see.
- [x] QA: snapshot of a fixture `$menu`/`$submenu`.

**Notes for later tickets**

- **HM-13:** REST requests never run `admin_menu`, so `GET /menu` has no snapshot of its own. Options: the Menus tab page passes its snapshot to the JS, or the last super-admin snapshot is stored. Decide in HM-13.
- **HM-12, HM-14:** the snapshot registers only for users the Hub is enabled for, like `LeanAdmin`. A super-admin who opted out of the Hub, or a role the Hub is off for, has none. Decide whether the URL block and the Menus tab need it for them.
- **HM-10:** source is the file that holds the code, so a page drawn by a shared library reports the plugin whose copy loaded first: the Hub's own settings page (HyperFields) shows Account Centre, and The Events Calendar pages can show Event Tickets (shared tribe-common). `wc-admin` pages (Analytics, AutomateWoo's runner) report WooCommerce. If the Advanced page needs better names, add an override map there.
- **HM-10:** the snapshot has `name` but not the plugin's display name. Resolve `source.id` with `get_plugins()` when the Advanced page or the tab needs it, not per request.

### M2: Config-driven sidebar

#### HM-07 · Render sidebar order, groups, headings and renames

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892751197197) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** HM-01, HM-05, HM-06
- **Stories:** 1.1, 1.2, 1.5
- **Files:** `src/Menu/MenuRenderer.php`, `assets/css/sidebar.css`

**Done 2026-11-25.** `src/Menu/MenuRenderer.php`, registered in `WicketAdminHub::plugin_setup()` after `MenuSnapshot`; heading styles in `assets/css/sidebar.css`; tests in `./qa/tests/Unit/AdminHub/MenuRendererTest.php`. Checked live with WP-CLI on the local stack (admin, and a user with only Subscriber capabilities).

**Scope decided with Alex (2026-11-25):** HM-07 draws the full structure the menu describes, so no page drops out of the sidebar between tickets. It took these parts from later tickets:

- From HM-08: Hub items and sub-items placed under another parent render. Each links to its own screen. The highlight uses WordPress's own current page (below). HM-08 keeps the request-map highlight and its QA.
- From HM-09: `LeanAdmin::set_menu_order()`, `add_wc_top_level()`, `redirect_to_wc_screen()` and `promote_wc_subscriptions()` are removed. Order Management holds Orders, Subscriptions and Customers. The `wicket-orders`, `wicket-subscriptions` and `wicket-customers` pages are gone, and the dashboard's Customers tile links to `admin.php?page=wc-admin&path=/customers`. The item-specific rules in `menu-visibility.css` stay for HM-09.
- From HM-10 (interim): registered items the menu does not place follow the groups, after a divider, in WordPress order, with their sub-items that are not placed either. The Advanced page item comes last. `advanced[]` items are left out. HM-10 turns this into New pages with `known[]`.

How it works:

- The swap runs at the `submenu_file` filter (`PHP_INT_MAX`), not `parent_file` as in the M0 findings. It is the last hook before the sidebar prints, so every plugin's `parent_file` and `submenu_file` filter has run, and `get_admin_page_parent()` (after it) only sees the display copy. `adminmenu` (`PHP_INT_MIN`) puts `$menu`, `$submenu`, `$parent_file` and `$submenu_file` back.
- The display copy is built from the globals as core pruned them for the user, through `MenuSnapshot::build(…, withSources: false)` and `MenuSnapshot::keyOf()`. An item the user can't open (its capability, or for a top-level item one of its sub-items) is skipped. A group with nothing left is skipped with its heading. A Hub item with no sub-item left is skipped.
- Sub-items are the ones the menu lists. Registered sub-items the menu does not list are not shown (open question 6; HM-10).
- Headings: an empty-slug row (`wicket-hub-heading`, id `wicket-hub-heading-<group>`); an output buffer puts an `<h2>` into it. With "Show heading" off, or no heading, the row is a separator (`wicket-hub-heading--divider wp-menu-separator`), hidden from screen readers. The first group gets no row when it has no heading.
- Every placed row has class `wicket-hub-item`. The legacy hide rules in `menu-visibility.css` skip it (they used to hide Users, Order Management and Plugins once their links became absolute URLs; M0 finding 8). Unplaced rows don't get it, so those rules still hide the noise.
- Classes, id and icon of each registered item are kept; `menu-top-first`/`menu-top-last` are set per group. A Hub item's id is its key.
- Renames replace the title's text and keep badges and icons, parsed as HTML (memoized per title and label).
- Highlight: first the parent WordPress itself would light (`get_admin_page_parent()` run on the originals, which fixes post types shown under another menu: legacy Orders, Venues), then the filtered `$parent_file`. For each, `parent|submenu_file` (or `$plugin_page`, `$self`), then the parent alone, looked up by key in the display copy.
- The block editor, network admin and user admin keep WordPress's own menu.
- "Powered by Wicket" is not in the sidebar today (only the login logo title). Nothing prints after core's "Collapse menu".

**Acceptance criteria**
- [x] On a new site the sidebar shows the groups of story 1.1 in order, each with its heading. Dashboard has no heading.
- [x] A group with "Show heading" off shows only the divider.
- [x] Each item shows its shown-as name; count badges stay.
- [x] An item from an inactive plugin is skipped and leaves no empty group or dead link.
- [x] "Collapse menu" and "Powered by Wicket" stay at the bottom. (Collapse is printed by core after the menu; there is no "Powered by Wicket" in the sidebar.)
- [x] QA: rendered order and headings for the default; inactive-plugin case.

**Notes for later tickets**

- **HM-08:** a `wc-admin` page with a `path` (Customers) lights Order Management but not the sub-item: `$plugin_page` is `wc-admin` without the path. The request map (HM-11) fixes it. An unplaced sub-item's screen lights nothing.
- **HM-09:** the command palette still lists the registered names and pages (M0 finding 6). The `wicket-hub-hidden` class belongs in `MenuRenderer::itemRows()`, next to `wicket-hub-item`.
- **HM-10:** the Advanced page item is placed last by key (`MenuRenderer::ADVANCED_PAGE`). It isn't lit on an Advanced-list screen (Plugins, Tools).
- **HM-20:** the display copy adds one `build()` without sources per admin page load, plus one DOM parse per renamed title that holds markup. Not measured yet.
- Checked in the browser (Products screen, 1400px and 900px): headings and dividers expanded, folded and auto-folded (783–960px, text visually hidden there too), dark and light. No placed item is hidden by `menu-visibility.css`.
- **HM-20 (existing, not HM-07):** in core's auto-fold range the Hub sidebar keeps its 234px width while core hides item names, and the open item's label wraps beside its icon ("Prod / ucts"). Same before HM-07.

#### HM-08 · Render Hub items and moved sub-items

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892915862691) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** HM-07
- **Stories:** 1.3, 1.9

Rendering of Hub items and moved sub-items landed in HM-07 (see there); this ticket keeps the highlight and its QA.

**Acceptance criteria**
- [x] A Hub item renders as a top-level item with its sub-items. (HM-07)
- [x] A sub-item moved to another parent opens its original screen. (HM-07)
- [ ] The current screen highlights the item and sub-item it sits under in the Hub menu.
- [ ] Renaming or moving never changes where an item links to.
- [ ] QA: Hub item render; highlight on a moved sub-item's screen.

#### HM-09 · Hide items by role and retire the hard-coded sidebar

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220893117906880) · **Points:** dev 3 + qa 3 + review 1 = **7** · **Depends on:** HM-02, HM-03, HM-07 · **Needs:** open question 1
- **Stories:** 1.1, 1.4, 1.5
- **Files:** `src/Menu/MenuAccess.php`, `src/Admin/LeanAdmin.php`, `assets/css/menu-visibility.css`

**Acceptance criteria**
- [ ] `MenuAccess::canSee()`: super-admins see every item.
- [ ] A user with one or more roles from the role list sees an item when at least one of those roles is not in its `hidden_for`.
- [ ] The item's WP capability still applies.
- [ ] Users with no role from the role list follow the rule decided in open question 1.
- [ ] Hidden items stay registered and get the `wicket-hub-hidden` class.
- [ ] A group, its divider and its heading are hidden when the user can see no item in it.
- [ ] `LeanAdmin::set_menu_order()`, `add_wc_top_level()`, `redirect_to_wc_screen()` and the item-specific hide rules in `menu-visibility.css` are removed. (The four LeanAdmin methods went in HM-07; the CSS rules remain.)
- [ ] QA: super-admin, single role, two roles, a role nobody configured, no role from the list, capability still enforced.

#### HM-10 · Data-driven Advanced page and New pages

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892969728959) · **Points:** dev 3 + qa 1 + review 1 = **5** · **Depends on:** HM-09 · **Needs:** open questions 4, 6
- **Stories:** 1.7, 1.8

**Acceptance criteria**
- [ ] The Advanced page lists the `advanced[]` items that exist, with their source plugin. It replaces `advanced_catalog()`.
- [ ] Site Admins, super-admins and anyone with `manage_options` see an "Advanced" item with a count. Everyone else sees none.
- [ ] A menu item that is not in `known[]` goes to the bottom of the sidebar and into the New pages list until it is placed.
- [ ] On an existing site with no saved menu, every registered item the default does not map is a new page (decided).
- [ ] Placing a page adds it to `known[]`; it is visible to every role until a chip is turned off.
- [ ] QA: Advanced visibility; a new plugin page appears as new; first run on a site with unmapped plugins.

### M3: Block hidden pages by URL

#### HM-11 · Map admin requests to menu items

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220893117942716) · **Points:** dev 3 + qa 1 + review 1 = **5** · **Depends on:** HM-01, HM-06
- **Stories:** 1.4, 7.4
- **Files:** `src/Menu/RequestMap.php`

**Acceptance criteria**
- [ ] A request whose URL is a menu item's URL (`$pagenow`, `$plugin_page`, `post_type`, `taxonomy`, `path`) maps to that item's key, using the HM-01 findings.
- [ ] `post.php` (editing a single item) is never mapped, so it is never blocked (decided).
- [ ] A request with no match returns no key and is never blocked.
- [ ] QA: a mapping table test covering each screen type.

#### HM-12 · Block hidden pages opened by URL

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892969732695) · **Points:** dev 3 + qa 3 + review 1 = **7** · **Depends on:** HM-09, HM-11 · **Needs:** open question 8
- **Stories:** 1.4, 1.7, 7.4
- **Files:** `src/Menu/AccessGuard.php`

**Acceptance criteria**
- [ ] On `current_screen`, a request for an item the user cannot see redirects to the Dashboard with the notice "You don't have access to that page."
- [ ] An Advanced-page item is blocked for anyone who cannot see Advanced.
- [ ] Super-admins are never blocked. AJAX, REST, `admin-post.php` and `post.php` are never blocked.
- [ ] No redirect loop, including when the Dashboard is hidden for the role.
- [ ] QA: hidden page redirects; Advanced item opens for `manage_options`; AJAX and REST untouched; no loop.

### M4: Menus tab

#### HM-13 · REST routes to read, save and reset the menu

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892910283876) · **Points:** dev 3 + qa 3 + review 1 = **7** · **Depends on:** HM-02, HM-03, HM-04
- **Stories:** 1.11, 7.1
- **Files:** `src/Menu/MenuRestController.php`

**Acceptance criteria**
- [ ] `GET /wicket-admin-hub/v1/menu` returns the saved menu (or the default), the snapshot, New pages, the Advanced list and the role list with when it was fetched.
- [ ] `GET …?refresh_roles=1` fetches the role list from the MDP again.
- [ ] `PUT` validates and saves the whole menu; a malformed menu is rejected with a message and nothing changes.
- [ ] `DELETE` resets to the Wicket default.
- [ ] All three return 403 for anyone who is not a super-admin and need the REST nonce.
- [ ] QA: permission, validation and reset tests.

#### HM-14 · Menus tab shell, tree, Save and Reset

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892910283812) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** HM-13
- **Stories:** 1.1, 1.11, 4.5
- **Files:** `src/Admin/MenusTab.php`, `src/Admin/SettingsPage.php`, `assets/js/menus/store.js`, `assets/js/menus/tree.js`, `assets/css/menus-tab.css`

**Acceptance criteria**
- [ ] A "Menus" tab is added to Wicket > Hub and shown only to super-admins.
- [ ] The Menu tree shows groups, items and sub-items with "Visible to" chips; renamed items show the original name in grey italics.
- [ ] Chips come from the role list and stay readable with many roles (full name on hover and for screen readers).
- [ ] A role key that the MDP no longer lists is marked "Not in the MDP".
- [ ] "Refresh roles" fetches the role list again.
- [ ] Selecting an item, sub-item or group opens it in the side panel; nothing selected shows the empty prompt.
- [ ] Any change shows the unsaved-changes message.
- [ ] "Save menu" saves and shows the saved message.
- [ ] "Reset to Wicket default" asks for confirmation; Cancel changes nothing.
- [ ] QA: tab hidden for non-super-admins; save and reset round trip.

#### HM-15 · Item editor

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892970153500) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** HM-14
- **Stories:** 1.2, 1.3, 1.4, 1.7, 1.9
- **Files:** `assets/js/menus/editor.js`

**Acceptance criteria**
- [ ] "Shown as" holds the current name; a renamed item shows 'Renamed from "<original>"' and "Use original name".
- [ ] An empty "Shown as" goes back to the original name.
- [ ] "Visible to" has one chip per role in the role list; with none ticked it shows the item or sub-item "No one can see…" message.
- [ ] Move up and Move down reorder the item, crossing into the next group at the ends.
- [ ] "Send to Advanced page" is disabled for a Hub item with sub-items.
- [ ] "Delete Hub item" is disabled while it has sub-items, with "Move this item's sub-items first."
- [ ] Sub-items open in the same editor with "← Back to <parent>".
- [ ] QA: editor actions update the draft as expected.

#### HM-16 · Group settings, Add group, Add Hub item

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220893118152743) · **Points:** dev 3 + qa 1 + review 1 = **5** · **Depends on:** HM-14
- **Stories:** 1.5, 1.9

**Acceptance criteria**
- [ ] Group settings has "Show heading" (on by default), "Heading", "Visible to (whole group)", Move group up and down, and "Delete group".
- [ ] "Visible to (whole group)" applies to every item and sub-item in the group; items set differently keep their own chips.
- [ ] "Delete group" is disabled while the group has items, with "Move or hide this group's items first."
- [ ] "+ Add group" adds an empty group at the end and selects it.
- [ ] "+ Add Hub item" adds "New Hub item" to the selected group (or the last group), with every role ticked, and opens it.
- [ ] QA: group actions update the draft as expected.

#### HM-17 · Drag and drop and "Move to…"

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892970104101) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** HM-15, HM-16
- **Stories:** 1.3, 1.7, 1.8, 1.9
- **Files:** `assets/js/menus/tree.js`, `assets/js/menus/lists.js`

**Acceptance criteria**
- [ ] Dragging an item above or below another reorders it; dropping it on a group moves it there.
- [ ] Sub-items can be reordered, or dropped on another item to become its sub-item.
- [ ] An empty group shows "Empty group. Drag items here."
- [ ] Dragging an item to the Advanced list hides it, except a Hub item with sub-items.
- [ ] New pages and Advanced entries offer "Move to…" a group; dragging out of the Advanced list puts an item back.
- [ ] New pages shows "Nothing new. Every page is placed." when empty.
- [ ] QA: drag actions update the draft as expected.

#### HM-18 · Live sidebar follows the draft

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892910685909) · **Points:** dev 3 + qa 1 + review 1 = **5** · **Depends on:** HM-14
- **Stories:** 1.3, 1.11
- **Files:** `assets/js/menus/live-sidebar.js`

**Acceptance criteria**
- [ ] On the Menus tab, the real `#adminmenu` reorders, relabels, regroups and hides items as the draft changes.
- [ ] Leaving the page without saving shows the saved sidebar again; other staff never see the draft.
- [ ] QA: a draft change shows in the sidebar; a reload without saving reverts it.

### M5: Preview as

#### HM-19 · Preview the menu as a role

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892916140687) · **Points:** dev 5 + qa 1 + review 1 = **7** · **Depends on:** HM-14
- **Stories:** 1.10, 7.4
- **Files:** `assets/js/menus/preview.js`

**Acceptance criteria**
- [ ] "Show preview" opens a panel; "Preview as" offers Wicket super-admin (everything) and lets the admin pick one or more roles from the role list. (The prototype's fixed choices assumed five roles.)
- [ ] The preview is headed "As <role>" (or the roles joined with "+") and shows exactly the sidebar those roles would see, including the Advanced count when they see Advanced.
- [ ] Several roles show everything any of them can see.
- [ ] "Try opening a page by its address" shows the blocked notice or "opens for <role>".
- [ ] Preview never saves or changes anything.
- [ ] QA: the JS rule gives the same result as `MenuAccess::canSee()` on a shared fixture.

### M6: Quality and Atlas

#### HM-20 · Accessibility and performance pass

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892916280260) · **Points:** dev 1 + qa 3 + review 1 = **5** · **Depends on:** HM-17, HM-19 · **Needs:** the "Performance limit" open question in the requirements
- **Stories:** 6.x

**Acceptance criteria**
- [ ] Every Menus tab action works with the keyboard alone (Move buttons replace drag and drop).
- [ ] Chips, switches and the editor have screen-reader names; headings in `#adminmenu` are announced.
- [ ] Menu build time is measured on a site with every plugin active and stays within the agreed limit.
- [ ] No MDP call and no extra database query per admin page load.

#### HM-21 · Update the Atlas package doc

- **Asana:** [task](https://app.asana.com/1/1138832104141584/project/1217836891562554/task/1220892910685845) · **Points:** dev 1 + qa 1 + review 1 = **3** · **Depends on:** HM-13
- **Files:** `wicket://atlas/packages/wicket-wp-admin-hub.md`, `wicket://atlas/proposals/feature-admin-hub-menus-tab.md`

**Acceptance criteria**
- [ ] The package doc lists the option key, REST routes, `WICKET_HUB_SUPER_ADMINS`, the `wicket_admin_hub_roles` filter, `SuperAdmins::isSuperAdmin`, `RoleCatalog` and `MenuAccess::canSee`.
- [ ] The "Menu hiding uses CSS" note describes the class-based hiding.
- [ ] The plan's `pending: true` flags are removed for the shipped surfaces, and `atlas-cli lint` passes.

## UI copy (from the stories)

| Where | Text |
|---|---|
| Tree help | Click any item or sub-item to rename it. Drag to reorder or move between groups. Grey italic names are what the plugin calls it. |
| Empty group | Empty group. Drag items here. |
| Nobody ticked (item) | No one can see this item. It will only appear on the Advanced page. |
| Nobody ticked (sub-item) | No one can see this sub-item. |
| New pages heading | New pages: at the bottom of the sidebar until placed |
| New pages empty | Nothing new. Every page is placed. |
| Advanced list | Hidden from the sidebar. Site Admins and super-admins reach these from Advanced. Drag a sidebar item here to hide it. |
| Show heading help | On (default): the heading shows above the group. Switch it off to show only the divider line. |
| Whole-group roles help | Applies to every item and sub-item in this group. Items set differently keep their own chips in the tree. |
| Delete group disabled | Move or hide this group's items first. |
| Delete Hub item disabled | Move this item's sub-items first. |
| Hub item description | Groups pages you drag under it |
| Unsaved | You have unsaved changes. The live sidebar shows them; staff won't see them until you save. |
| Saved | Menu saved. Every role sees the change on their next page load. |
| Reset confirmation | This replaces this site's menu with the Wicket default. Your changes will be lost. (Reset menu / Cancel) |
| Blocked page | You don't have access to that page. |

## Tests to add in `./qa`

- `SuperAdmins`: constant missing, single email, list, case and whitespace; `super_admin` and `administrator` roles; other roles don't count.
- `RoleCatalog`: pagination, de-duplication, Ignore Roles dropped, spaces-to-underscores keys, failed fetch keeps the last good list; `cached()` never fetches; filter output validated; page cap.
- `MenuConfig`: sanitizing, malformed entries dropped, unlisted role keys kept, empty label becomes `null`, reset deletes the option; default when no option or another version; duplicate keys; one level of sub-items; read memoized.
- `MenuAccess`: super-admin, single role, combined roles, a role nobody configured, user with no role from the list, capability still enforced; the same fixture checked against the JS Preview rule.
- Renderer: empty group hidden, inactive plugin leaves no gap, new item lands at the bottom; first run sends unmapped items to New pages. (HM-07: `MenuRendererTest` covers order, headings, divider, renames, pruning, unplaced items, highlight and the swap.)
- `AccessGuard`: hidden page redirects; `post.php` never blocked; Advanced page item opens for `manage_options`; AJAX and REST untouched; no redirect loop.
- REST: 403 for anyone who is not a super-admin; PUT rejects a malformed menu.

## Open questions (owners in the Atlas plan)

| # | Question | Status | Answer |
|---|---|---|---|
| 1 | Do roles that aren't in the MDP role list (WordPress and WooCommerce built-ins, membership tiers, MDP tags) ignore the chips? | Open | Proposed: yes. |
| 2 | Is the five-role set final? | Answered 2026-11-25 | No. Roles are fetched from the MDP. There are more than five and they differ between environments. See "Roles" and HM-03. |
| 3 | Which starter capabilities do the five roles get when the Hub creates them? | Withdrawn | The Hub no longer creates roles. The base plugin creates them at login and User Role Editor sets capabilities. |
| 4 | Who sees an unplaced new page in the sidebar before it is placed? | Open | |
| 5 | On the first save of an existing site, do unmapped items go to New pages? | Answered 2026-11-25 | Yes. |
| 6 | Sub-items the default does not list (Gravity Forms Settings, Events Calendar Settings): Advanced or shown? | Open | |
| 7 | Is `post.php` for a hidden post type blocked too? | Answered 2026-11-25 | No. |
| 8 | Where does a blocked person land if the Dashboard is hidden from their role? | Open | |
| 9 | Local, staging and test sites need `WICKET_HUB_SUPER_ADMINS` before anyone can open the Menus tab. | Answered 2026-11-25 | No longer needed: any `administrator` or `super_admin` is a super-admin. The constant adds Wicket staff who lack those roles. See HM-02. |
| 10 | `GET /roles` also returns organization-scoped roles (for example "Membership Manager"). Do they get chips, or only system roles? | Open | Proposed: every unique name, because the login sync copies both kinds to WordPress. |
| 11 | With roles from the MDP, the menu stores the roles an item is hidden for, so a new or unconfigured role sees every item. Is that acceptable, or should a new role see nothing until configured? | Open | Proposed: see everything (capabilities still apply). |
| 12 | HPOS order edit (`admin.php?page=wc-orders&action=edit`) maps to Orders, so it is blocked when Orders is hidden, but legacy `post.php` is never blocked. Treat `action=edit\|new` on `wc-orders*` as a detail screen? | Open | Proposed: yes; same for Gravity Forms entry view. |
