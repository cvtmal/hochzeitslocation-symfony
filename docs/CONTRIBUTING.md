# Working on hochzeitslocation.ch

This guide is for you if you want to change how the website looks and you are not a programmer. You describe what you want, Claude does the technical work on your Mac, you look at the result, and Damian puts it live.

**You cannot break the live website.** You work on a copy on your own Mac, and nothing goes live until Damian publishes it.

## What you need

- A MacBook with about 15 GB of free space
- A paid Claude plan (Pro or higher) and the [Claude desktop app](https://claude.com/download)
- A free [GitHub](https://github.com) account. If you have none, Claude helps you create it during the setup. Damian needs your username; then accept the invitation you get by e-mail

You work in the **Code** tab of the Claude app. The normal chat can't run the website on your Mac. You don't have to install anything else called "Claude Code".

## Set up your Mac (once)

Plan about an hour. Most of it is waiting for downloads.

1. In Finder, press **Shift + Cmd + H** to open your home folder. Create a new, empty folder there called `hochzeitslocation`. Don't put it on the Desktop, in Documents or in iCloud Drive.
2. Open the Claude app and click the **Code** tab.
3. Under the prompt box, choose **Local**, then **Open folder…**, and pick the folder you just created. Leave **Worktree** off.
4. Copy this text into the prompt box and send it:

```text
Please set up the website project "hochzeitslocation" on this Mac.

I am a web publisher and know WordPress, but I am not a programmer. Do everything
you can yourself. When I have to click, install or sign in somewhere, tell me
exactly what to do in simple words, one step at a time, and wait for me.

1. Ask me whether I have a GitHub account. If not, help me create a free one at
   https://github.com/signup. Then ask for my GitHub username and write me a short
   message with it that I can send to Damian, so that he can invite me to the
   project. Don't wait for the invitation, go on with the next step.
2. Check that Git works on this Mac. If it doesn't, start Apple's installer for the
   command line tools (xcode-select --install) and wait until I say it is finished.
3. Download https://github.com/cvtmal/hochzeitslocation-symfony.git into this folder,
   directly and not into a subfolder. If GitHub asks for a login, help me install the
   GitHub CLI and sign in first.
4. Read the file .claude/skills/contributor/SKILL.md and follow its section
   "First-time setup" from start to end.

At the end, show me the website running on my Mac.
```

Claude asks for your permission before some steps. It will also ask you to install **Docker Desktop**, a free app that runs the website on your Mac, much like Local or MAMP for WordPress.

You are done when you see the website at <http://localhost:8080>. The venues there are invented examples, so it doesn't look exactly like the live site. The dark bar at the bottom only exists on your Mac.

If it stops halfway, write: `Continue the first-time setup from the contributor skill.`

## Make a change

Open the Claude app, click **Code**, choose the folder `hochzeitslocation` and start a new session for each topic. Then say what you want, as you would tell a colleague:

- "Make the venue cards on the listing page a bit more spacious on phones."
- "The heading on the home page should say …"
- "Here is a screenshot. I want the button to look like this."

Name the page, and say whether you mean phone, desktop or both. Look at the result at <http://localhost:8080> and keep going until you like it.

When you are happy, write: **"This is ready. Please check it and send it to Damian."**

| In WordPress | Here |
|---|---|
| Theme template files | `templates/` |
| Theme CSS | `assets/styles/` |
| Fixed texts in the theme | `translations/` |
| Posts, pages, media library | The back office at `/admin`. Not part of this work; ask Damian |
| Staging site | The copy on your Mac |

Changes to the design and the fixed texts are yours to try. If something needs the database, a new function or the server, Claude tells you, and you talk to Damian first.

## How your change goes live

In WordPress you press "Update" and it's live. Here a change passes four stations:

```text
Your Mac  →  Pull request  →  Automatic checks  →  Damian merges  →  Damian publishes
 (you)        (Claude)         (GitHub, 3–6 min)    (his OK)          (now it's live)
```

1. **Pull request.** Claude uploads your change to GitHub as a proposal. It has its own page where you and Damian can see and discuss it. Drag a before and an after screenshot into the description; that helps Damian most.
2. **Automatic checks (CI).** With every upload, GitHub tests the whole website: does everything still work, is the code clean, are the pages still small and fast?
   - Yellow dot: still running.
   - Green tick: all fine, Damian can look at it.
   - Red cross: something doesn't fit. This is normal and nothing is broken. Write to Claude: **"The checks are red. Please find out why and fix it."**
3. **Merge.** Damian reads the change. If he wants something different, he leaves a comment, and you tell Claude: **"Damian left comments. Please look at them with me."** When he agrees, he merges it into the main version, called `main`.
4. **Publishing (CD, the "deploy").** Damian starts this by hand, often for several changes together. So **merged does not mean live**. Only after this step do visitors see your change.

## Good to know

- One topic per pull request. Small changes get online faster.
- Never write passwords or customer data into the project or a pull request. Others can read them.
- Leave the merge button, the **Merge when ready** switch and the **Actions** tab on GitHub to Damian.
- Finished for the day? Write "Please stop the website on my Mac" and quit Docker Desktop.
- Something is strange? Tell Claude what you see and add a screenshot. If that doesn't help, ask Damian.
