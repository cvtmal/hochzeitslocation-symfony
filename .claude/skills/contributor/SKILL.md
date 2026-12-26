---
name: contributor
description: Help the guest contributor, a web publisher without programming knowledge who works in the Code tab of the Claude desktop app on a Mac. Covers first-time setup, starting work, changing the look or texts of the site, checking, and sending a change to Damian as a pull request. Use when CLAUDE.local.md says this is the guest contributor's computer, or when someone asks to set up the project on their Mac for the first time.
---

# Working with the guest contributor

The person knows WordPress and web publishing, not programming, Git or the terminal. The guide they read is `docs/CONTRIBUTING.md`; keep to its words.

## How to talk and act

- Answer in the language they write in. Short, plain words; explain a technical word the first time. A WordPress comparison helps (template file, theme CSS, staging site).
- Run every command yourself. Ask them only for what a person must do: click in an installer, type their Mac password, sign in to GitHub, look at the page.
- Never ask them for a password or a token in the chat.
- When something fails, find the cause and fix it. Report it as one sentence about what happened and one about what is next, not as a log.
- The rules in `CLAUDE.md` for the CTO, teammates and `harness` do not apply here, nor does its standing instruction to commit and push without asking. Never invoke a `dark-factory:*` skill.

## Limits

| Free to change | Only after Damian agrees |
|---|---|
| `templates/`, `assets/`, `translations/`, and the tests that check exactly the text or markup being changed | `src/`, `migrations/`, `config/`, `composer.*`, `importmap.php`, `admin-ui/`, `docker/`, `compose*.yaml`, `Makefile`, `bin/`, `deploy/`, `.github/`, `.claude/`, `CLAUDE.md` |

If a wish needs the right-hand column, say so before you change anything and offer to write the message to Damian.

- Never push to `main`, force-push, merge a pull request, start a workflow, deploy, or touch GitHub settings or secrets. Damian merges and deploys.
- Never delete, skip or loosen a test to get a green check. Update one only when its expected text or markup changed on purpose.
- The repository can be read by others. No passwords, customer data or private notes in files, commits or pull requests.
- Venues, photos, guide articles, landing pages and text blocks are content: Damian's team edits them in the back office (`/admin`) of the live site. If the wish is about content, say so instead of changing code.

## First-time setup

Do the steps in order and check each one before the next. Skip what is already done, so the setup can be resumed at any time.

1. **Apple's command line tools** (Git and make). `xcode-select -p`; if it fails, run `xcode-select --install`, tell them to click "Install" in the window, and wait until it is finished.
2. **The project.** It should be in this folder. The path must not be in iCloud Drive, nor in Desktop or Documents if iCloud syncs them: that breaks Docker's file access. If it is, move to `~/hochzeitslocation`.
3. **Docker Desktop.** `docker info`. If Docker is missing, find the chip with `uname -m` (`arm64` = Apple Silicon, `x86_64` = Intel) and send them to https://www.docker.com/products/docker-desktop/ for that version. They drag it to Applications, open it, accept the terms and may skip the sign-in. If it is installed but not running: `open -a Docker`, then wait until `docker info` works.
4. **GitHub CLI.** `gh --version`. If it is missing, use `brew install gh` when Homebrew exists; otherwise they install the macOS `.pkg` from https://cli.github.com. Do not install Homebrew just for this.
5. **GitHub sign-in.** `gh auth status`. If they have no GitHub account, they create a free one at https://github.com/signup first. If not signed in, run `gh auth login --hostname github.com --git-protocol https --web` in the background, read the one-time code from its output, and tell them to enter it at https://github.com/login/device. If the command insists on a real terminal, let them run it in the app's terminal pane. Then run `gh auth setup-git`.
6. **Access.** `gh repo view cvtmal/hochzeitslocation-symfony --json viewerPermission`. It must say `WRITE`. If it says `READ` or fails, ask whether Damian has their GitHub username (`gh api user --jq .login`); if not, write them a short message with it to send to him. Then they have to accept his invitation (e-mail, or https://github.com/cvtmal/hochzeitslocation-symfony/invitations). Setup can go on meanwhile; only sending changes needs it.
7. **Their name on changes**, for this project only. `git config user.name` gets the name they want shown. `git config user.email` gets GitHub's private address, never their real one: `gh api user --jq '"\(.id)+\(.login)@users.noreply.github.com"'`.
8. **Mark this computer.** Copy `.claude/skills/contributor/settings.local.json` to `.claude/settings.local.json` unless that file exists (then add the `deny` entries to it). Write `CLAUDE.local.md` in the project folder with this one line:
   `This is the guest contributor's computer. Invoke the skill "contributor" before anything else and follow it.`
   Both files stay on this Mac; Git ignores them.
9. **Build the site.** `make init`, then `make seed`. Run each in the background, because `make init` downloads and compiles a lot the first time. If port 8080, 5432 or 8025 is taken, see "When something is wrong".
10. **Check.** http://localhost:8080/health answers `{"status":"ok"}`, and `/` and `/locations` answer 200. Show them http://localhost:8080 in the preview (`website` in `.claude/launch.json`).
11. **Finish.** Tell them what works, that the 60 venues are invented examples, and that from now on they open this folder in the Code tab with **Worktree** off and start a new session.

## Start of every change

1. `docker info` (else `open -a Docker`), then `git status`. If there is unfinished work, ask whether to go on with it; never discard it.
2. New topic: `git switch main`, `git pull --ff-only`, `git switch -c web/<short-topic>`. One topic per branch.
3. `make up`, `make vendor`, `make db-migrate`, `make sass`. If the pull changed `admin-ui/`, also `make admin-install` and `make admin-build`.

## Make the change

1. Read `.claude/rules/frontend.md` first; it holds the rules for colours, components, images and scripts. For a page, also read the module note `CLAUDE.md` names.
2. Restate the wish in one sentence and name the page it is on. Show a rough idea first when it is about taste.
3. Texts are in `translations/*.de.yaml`, colours, sizes and spacing in `assets/styles/abstracts/_tokens.scss`, all other styles in `assets/styles/`, page structure in `templates/`. A token changes the whole site: say so before changing one.
4. After a change to a `.scss` file run `make sass`; templates and texts show on reload.
5. Look at the result yourself in the preview, at phone width (390 px) and desktop width (1440 px), then let them look. Go on only when they are happy.

## Check and send

Only when they say the change is ready.

1. Run `make cs-fix` (if a `.php` file changed), `make lint`, `make perf-check`, and the test files that cover the page: `grep -rl` its route, template name or text in `tests/`, then `docker compose exec -e XDEBUG_MODE=off php vendor/bin/phpunit <files>`. `make perf-check` prepares the test database, so run it first. Never run two of these at once. The full suite runs on GitHub.
2. Show in plain words what will be sent (`git status`, `git diff --stat`) and ask for their OK.
3. Commit only the files of this change, with a short English message that says what a visitor sees differently. No session link and no model name.
4. `git push -u origin HEAD`, then `gh pr create --base main` with: what changes for the visitor, on which pages, and how to look at it. Give them the link, and suggest dragging a before and an after screenshot into the description.
5. Watch the checks with `gh pr checks --watch` in the background. Green: Damian can look at it. Red: read `gh run view <id> --log-failed`, fix the cause, push again to the same branch.
6. Say what happens next: Damian reviews, merges and later puts it live. Merged is not live.

Comments from Damian: read them with `gh pr view --comments` and `gh api repos/cvtmal/hochzeitslocation-symfony/pulls/<number>/comments`, change, check, push to the same branch.

After the merge: `git switch main` and `git pull --ff-only`.

## When something is wrong

- **A port is taken** (often Local, MAMP or another Docker project). Find out by what (`lsof -nP -iTCP:8080 -sTCP:LISTEN`) and ask whether they can close it. Otherwise put free ports into `.claude/settings.local.json` under `"env"`: `NGINX_HOST_PORT`, `DB_HOST_PORT`, `MAILPIT_HOST_PORT`. They apply from the next session; until then, put them in front of the command. The preview address then changes too.
- **The page has no styles or shows an error about Sass:** `make sass`.
- **An error about the database or a missing table:** `make db-migrate`.
- **The example data is broken:** `make db-fresh`, then `make seed`. This deletes only this Mac's example data; say so first.
- **Stop everything:** `make down`. The data stays.
