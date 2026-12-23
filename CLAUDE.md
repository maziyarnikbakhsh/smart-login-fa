# Smart Login — project rules for Claude Code

WordPress / WooCommerce plugin. Shortcode `[smart_login_form]`: login + registration
with email verification (code + link), bot protection, lockout, forgot-password,
optional WooCommerce integration. Class prefix `SML_`. OOP, WordPress coding standards.

Repo: `github.com/maziyarnikbakhsh/smart-login-fa` (private). This repo is the plugin root
(no wrapper folder). It was split out of the `smart_login` monorepo with history kept.

## Language

- **All project content is English** — code, comments, docblocks, commit messages,
  `readme.txt`, this file. Never write Persian in the repo.
- The user often writes to Claude in Persian for convenience; reply language may
  follow the user, but nothing Persian goes into a committed file — **except** the
  translation catalogues in `languages/` (`*.po`), whose whole purpose is holding
  Spanish and Persian text. The English source strings stay the single source of truth.

## Git workflow — two Claude Code instances share this repo

Two machines/sessions work on this project. To stay in sync:

1. **At the start of every session and before every push**, run
   `git pull --rebase origin main`.
2. After each self-contained change: `git add -A` → `git commit` (English message)
   → `git pull --rebase origin main` → `git push origin main`. Do this automatically,
   without asking each time.
3. One logical change per commit — commit at natural stopping points, not after
   every tiny edit.
4. If `git pull --rebase` reports a conflict, or `git push` is rejected: **stop and
   surface it**. Never `git push --force` to get past a conflict.
5. Never run both Claude Code instances editing this working tree at the same time.
   Finish and push from one before starting the other.

## Translations (i18n)

- Shipped locales: `es_ES`, `fa_IR` (RTL). Source language is English, text domain `smart-login`.
- All user-facing strings must go through `__()` / `esc_html__()` etc. with the
  `smart-login` domain — including the ones handed to the admin UI kit (`SML_Admin_UI::kit_strings()`).
- After adding or changing any string: `python bin/i18n.py pot`, then
  `python bin/i18n.py update`, translate the new empty `msgstr`s in
  `languages/smart-login-es_ES.po` and `-fa_IR.po`, run `python bin/i18n.py check`,
  then `python bin/i18n.py mo`. Commit the `.pot`, `.po` and `.mo` files together.
- RTL: front-end rules live at the end of `public/css/smart-login.css`, admin rules at
  `admin/assets/sml-admin.css`, written with logical properties. `admin/assets/slui-*` is the
  Smart Nik UI kit, used unchanged. Prefer direction-neutral CSS.

## Versioning

- Follow semantic versioning. Bump the version on any user-facing or security change:
  `smart-login.php` header `Version:`, the `SML_VERSION` constant, and `readme.txt`
  `Stable tag:` must always match.
- Add a `readme.txt` changelog entry (newest first, under `== Changelog ==`) for
  every version bump.

## Build / packaging

- Do **not** create a zip file after developing the plugin, unless asked. The zip
  that users download is built by GitHub, not locally (see Releases).
- Keep to the standard WordPress plugin file layout already in place.

## Releases (GitHub)

The latest version must always be in the repository's **Releases** section.
After the commit that bumps the version is pushed to `main`:

1. Tag it: `git tag v<version>` (the tag must equal the plugin header `Version:`).
2. Push the tag: `git push origin v<version>`.
3. `.github/workflows/release.yml` then builds `smart-login-fa-<version>.zip` (folder
   `smart-login-fa`) and publishes the Release with that version's changelog entry
   from `readme.txt`. Check the Actions tab if the Release does not appear.

## Auth note

The `gh` CLI on at least one machine is signed in as a different GitHub account that
cannot see this private repo, so `gh api` / `gh pr create` may fail. Plain `git`
(clone / pull / push) works. For a PR, push the branch and open it in the browser.
On Windows, `git config core.longpaths true` is needed in this clone.
