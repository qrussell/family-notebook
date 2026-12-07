# Releasing Family Notebook

GitLab (`gitlab.cielocloud.dev/lab/family-notebook`) is the main repository. A push mirror copies branches and tags to GitHub (`qrussell/family-notebook`). Each site builds its own release from the same tag:

| Where  | What runs                         | Result                                                           |
|--------|-----------------------------------|------------------------------------------------------------------|
| GitLab | `.gitlab-ci.yml`                  | GitLab release, zip in the project's package registry            |
| GitHub | `.github/workflows/release.yml`   | GitHub release with `family-notebook.zip` (used by the auto-updater) |

Both run `bin/build-zip.sh`, so the zips have the same contents.

## Cutting a release

1. Bump the version in three places:
   - `Version:` in `family-notebook.php`
   - `Stable tag:` in `readme.txt`
   - `version` in `package.json`
2. Write the release notes in two places, with the same changes in each:
   - a `## x.y.z (YYYY-MM-DD)` section at the top of `CHANGELOG.md`. This section becomes the release notes on **both** GitLab and GitHub, word for word, so use full links (not `docs/...` paths).
   - a short `= x.y.z =` entry under `== Changelog ==` in `readme.txt`, for WordPress.

   `bin/release-notes.sh x.y.z` prints exactly what the release pages will show. If you later edit an old CHANGELOG section, run the **Sync release notes** workflow on GitHub (Actions tab) to update the GitHub release pages.
3. Commit, then tag and push:

   ```bash
   git tag -a v1.1.5 -m "Family Notebook 1.1.5"
   git push origin main
   git push origin v1.1.5
   ```

The build fails if the tag doesn't match the `Version:` header.

4. After the tag is pushed, update the website in a separate MR: set `data-version` on `<html>` in `docs/index.html` to the new version (every version shown on the page is filled from it). Then run `python3 bin/build-guide-page.py` so the user guide page (`docs/guide/index.html`) shows the same version, and commit both. The `site-version` CI job flags the page when it differs from the latest tag. The site is live as soon as that MR merges.

To build a zip locally, run `bin/build-zip.sh` on Linux, macOS or Git Bash, or `build-zip.ps1` on Windows.

## One-time setup

### GitLab runner (on the GitLab server)

The jobs use the Docker executor with the `node:22-bookworm` image.

1. Install Docker on the server, or on any machine that can reach the GitLab server.
2. Install the runner:

   ```bash
   curl -L https://packages.gitlab.com/install/repositories/runner/gitlab-runner/script.deb.sh | sudo bash
   sudo apt-get install gitlab-runner
   ```

3. In GitLab, open the project and go to **Settings → CI/CD → Runners → New project runner**. Tick **Run untagged jobs**, create the runner and copy its `glrt-…` token.
4. Register the runner:

   ```bash
   sudo gitlab-runner register \
     --url https://gitlab.cielocloud.dev \
     --token glrt-XXXXXXXX \
     --executor docker \
     --docker-image node:22-bookworm
   ```

5. The runner needs outbound HTTPS to `registry.npmjs.org`, Docker Hub and `registry.gitlab.com` (for the release-cli image).
6. Optional but recommended: under **Settings → Repository → Protected tags**, protect `v*` so only maintainers can publish releases.

### Push mirror to GitHub

Set this up under **Settings → Repository → Mirroring repositories**:

- URL: `https://github.com/qrussell/family-notebook.git`
- Direction: Push
- Password: a GitHub fine-grained token for that repo with **Contents: Read and write** and **Workflows: Read and write**. Without the Workflows permission, GitHub rejects pushes that change `.github/workflows/`.

On GitHub, make sure Actions are enabled for the repository (**Settings → Actions → General**). The workflow uses the built-in `GITHUB_TOKEN`, so it needs no secrets.
