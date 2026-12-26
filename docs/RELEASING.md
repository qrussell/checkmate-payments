# Releasing CheckMate Payments

GitLab (`gitlab.cielocloud.dev/lab/checkmate-payments`) is the main repository. A push mirror copies `main` and `v*` tags to GitHub (`qrussell/checkmate-payments`). Never push to GitHub directly. Each site builds its own release from the same tag:

| Where  | What runs                         | Result                                                                 |
|--------|-----------------------------------|------------------------------------------------------------------------|
| GitLab | `.gitlab-ci.yml`                  | GitLab release, zip in the project's package registry                  |
| GitHub | `.github/workflows/release.yml`   | GitHub release with `checkmate-payments.zip` (used by the auto-updater) |

Both run `bin/build-zip.sh`, so the zips have the same contents, and both publish `bin/release-notes.sh`, so the notes match.

Every release must keep the **Check for updates** link on the add-on's Plugins row (drawn by the license SDK's client, `cielo-license/class-cielo-license-client.php`). Three checks stop a release without it: `bin/build-zip.sh` refuses to build the zip (it checks the staged main file registers with the SDK and the SDK has the link, and where PHP is installed it also starts the SDK's client with `tests/release/check-for-updates-link.php` and checks that the link appears), `tests/unit/ReleaseLinksTest.php` (part of `composer test`, which the GitHub workflow runs on the tag), and `tests/e2e/test_license.py::test_check_for_updates_link` (the GitLab release waits for e2e).

On merge requests and `main`, GitLab also runs the checks: PHP syntax on 7.4 and 8.3, the PHPUnit tests, the blocking PHPCS rules in `phpcs.xml.dist`, and a full WordPress Coding Standards report that is allowed to fail. The GitHub workflow runs the same checks on the tag before it releases.

Updates go through Cielo Cloud's license server, by the license SDK in `cielo-license/` (copied unchanged, never edited here) with the store's settings in `cielo-license.json`; both must be in the zip. The server points licensed sites at this repo's GitHub releases, where the plugin downloads the first asset, `checkmate-payments.zip`, and checks it against GitHub's SHA-256.

## Cutting a release

All code changes for the release must already be merged. Do the bump in a `release/X.Y.Z` branch with one commit, "Release X.Y.Z: <headline>", through a merge request.

1. Bump the version in two places:
   - `Version:` and `CHKM_PAY_VERSION` in `checkmate-payments.php`
   - `Stable tag:` in `readme.txt`

   Also check `Tested up to:` in `readme.txt` against the latest WordPress release and raise it after trying the plugin on that version. WordPress reads it from the release's tag, so sites show "not tested with your current version of WordPress" until a release carries the new value.
2. Write the release notes in two places, with the same changes in each:
   - a `## X.Y.Z (YYYY-MM-DD)` section at the top of `CHANGELOG.md`: a one-line summary, then `### New`, `### Security`, `### Fixes`, `### Under the hood`, `### Upgrading` as needed. This section becomes the release notes on **both** GitLab and GitHub, word for word, so write for site owners and use full links (not `docs/...` paths).
   - a short `= X.Y.Z =` entry under `== Changelog ==` in `readme.txt`, for WordPress.

   `bin/release-notes.sh X.Y.Z` prints exactly what the release pages will show. If you later edit an old CHANGELOG section, run the **Sync release notes** workflow on GitHub (Actions tab) to update the GitHub release pages, and update the GitLab release description to match.
3. Check, then merge the release merge request on GitLab:

   ```bash
   bin/release-notes.sh X.Y.Z
   RELEASE_TAG=vX.Y.Z bin/build-zip.sh && unzip -l dist/checkmate-payments.zip
   ```

4. Tag the merge commit on `main` with an annotated tag and push it to GitLab:

   ```bash
   git fetch origin main && git checkout origin/main
   git tag -a vX.Y.Z -m "CheckMate Payments X.Y.Z"
   git push origin vX.Y.Z
   ```

The build fails if the tag doesn't match the `Version:` header, `CHKM_PAY_VERSION` or the `Stable tag`.

5. Once both release pages show the zip, update the website (see [Website](#website)), including its words about anything the release changed. CheckMate's **Settings → Add-ons** links to `https://github.com/qrussell/checkmate-payments/releases/latest`.

To build a zip locally, run `bin/build-zip.sh`. To run the checks: `composer install`, then `composer test`, `composer lint` and `composer lint:wpcs`. The browser tests need a CheckMate checkout beside this one; see `tests/e2e/README.md`.

## Preview releases

A preview uses a version with a `-beta.N` (or `-rc.N`) suffix, such as `0.1.0-beta.1`, in all three places, its own `## 0.1.0-beta.1 (date)` CHANGELOG section and the tag `v0.1.0-beta.1`. Use `beta` or `rc`, not `preview`: PHP's `version_compare()` reads a `p…` suffix as a patch level, so `0.1.0-preview.1` would count as newer than `0.1.0` and sites would never be offered the real release.

The GitHub workflow publishes any tag with a `-` as a **pre-release**. The update checker reads `releases/latest`, which skips pre-releases, so sites on a stable version are never offered a preview; a site running a preview is offered the next stable release. (While a repository has no stable release at all, the checker falls back to the highest tag, so a later preview reaches sites on an earlier one as GitHub's source zip.) GitLab has no pre-release flag; its release name carries the `-beta.N` tag.

## Verifying

- GitLab: the tag pipeline's `build` job uploads the zip to the package registry and `release` creates the release.
- GitHub: the mirror pushes the tag within about a minute and the **Release** workflow runs. `releases/latest` must show the new tag with exactly one asset, `checkmate-payments.zip`.
- The GitLab release description and the GitHub release body should both equal `bin/release-notes.sh X.Y.Z`.

## One-time setup

### GitLab

- **Runner:** the jobs use the instance's shared Docker runner with the `php`, `composer:2`, `debian:bookworm-slim` and `registry.gitlab.com/gitlab-org/release-cli` images. It needs outbound HTTPS to Docker Hub, `registry.gitlab.com`, Packagist and GitHub (Composer downloads).
- **Protected branch:** `main`, allowed to push: No one, allowed to merge: Maintainers.
- **Protected tags:** `v*`, allowed to create: Maintainers.

### Push mirror to GitHub

Under **Settings → Repository → Mirroring repositories**:

- URL: `https://github.com/qrussell/checkmate-payments.git`
- Direction: Push, "Mirror only protected branches" on
- Password: a GitHub fine-grained token for that repo with **Contents: Read and write** and **Workflows: Read and write**. Without the Workflows permission, GitHub rejects pushes that change `.github/workflows/`.

On GitHub, make sure Actions are enabled for the repository (**Settings → Actions → General**). The workflows use the built-in `GITHUB_TOKEN`, so they need no secrets.

## Keeping in step with CheckMate

The add-on uses only the hooks listed in CheckMate's `docs/ADDON-API.md` (add-on API version 1). Before a release:

- If the add-on now needs a CheckMate version newer than the oldest one with the add-on API, set `CHKM_PAY_REQUIRES` in `checkmate-payments.php` to that version, and say so under `### Upgrading`. Sites on an older CheckMate then see a notice and the add-on stays off.
- The `e2e` CI job tests against CheckMate's `main` from its GitHub mirror (`CORE_REF`). Run a pipeline with `CORE_REF` set to a CheckMate release tag to check the add-on against the version sites run.
- Release the add-on after the CheckMate release it needs, so its Requires check never points at a version sites can't get yet.

## Website

The website is `docs/index.html` (with `docs/assets/` and `docs/CNAME`), served by GitHub Pages from `main` at https://payments.checkmate.cielocloud.org/. Everything in `docs/` is public, this file included, and none of it goes into the plugin ZIP.

- After a release is tagged and its download works, open a separate MR that changes `data-version` on `<html>` and the `js-version` texts to the new version, and the **Updates** row under what leaves your site and the guide note in the questions if they still say "next preview". `tests/unit/WebsiteTest.php` fails if the page shows a version ahead of the plugin, or if its WordPress, PHP or CheckMate requirements differ from the plugin header and readme.
- Keep links to the CheckMate website (https://checkmate.cielocloud.org/) pointing at sections that exist there (`#features`, `#install`, `guide/`).
- One-time setup: on GitHub, **Settings → Pages → Deploy from a branch → `main` / `/docs`**, custom domain `payments.checkmate.cielocloud.org`, then **Enforce HTTPS** once the DNS check passes. DNS: `CNAME payments.checkmate → qrussell.github.io`.
