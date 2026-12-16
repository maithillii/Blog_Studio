# Blog Studio: AI Blog Generator & Auto-Publisher

Blog Studio turns a topic into a finished blog post with a matching cover image, using Google Gemini, and publishes it straight into a website's MySQL database. One install can manage several websites.

**Stack:** PHP 8 · MySQL (PDO) · Google Gemini API (text + image) · vanilla JavaScript · Apache

<!-- Add a screenshot or short GIF here: docs/screenshot.png -->

## Features

- **One-click drafts.** Enter a topic, the site name and (optionally) the audience. Gemini writes the title, heading and body, and generates a cover image.
- **Self-checking output.** If a draft comes back incomplete or malformed, the app rewrites it automatically before saving.
- **Resilient AI calls.** Falls back to other models and retries with exponential back-off when Gemini is busy or rate-limited.
- **Multi-site publishing.** Each site points to its own MySQL database. On first connect, the app creates the `blogs` table if it doesn't exist.
- **Manual editing.** You can add, edit and delete posts by hand from the same screen.

## How it works

```
Browser (index.php) ──fetch──▶ api.php ──▶ Blog_API.php ──▶ Gemini_Service.php ──▶ Gemini API
                                         └──▶ Sites.php ──▶ Database.php (PDO) ──▶ site's MySQL `blogs` table
```

## Security

- API keys are read from `.env` and are never sent to the browser.
- `.htaccess` blocks web access to `.env`, `config.php`, `sites.json` and `lib/`.
- Access control: with `APP_PASSWORD` empty, only requests from localhost are accepted. With it set, the page and the API both require a login (HTTP Basic Auth).
- All queries use PDO prepared statements. Database names are validated against a strict pattern, and MySQL system databases are blocked.
- Everything shown in the page is HTML-escaped.

## Setup

Requirements: PHP 8.0+ with `curl` and `pdo_mysql`, MySQL or MariaDB, Apache (XAMPP works).

1. Clone into your web root, for example `C:\xampp\htdocs\blog_studio`.
2. Copy `.env.example` to `.env` and add your Gemini key from [Google AI Studio](https://aistudio.google.com/apikey):
   ```
   GEMINI_API_KEY=your_gemini_api_key
   APP_USER=admin
   APP_PASSWORD=          # set this if the tool is reachable from other machines
   ```
3. Set your MySQL login in `config.php` (`DB_HOST`, `DB_USER`, `DB_PASS`).
4. Open `http://localhost/blog_studio/` and add a site: give it a name and the MySQL database that website already reads blog posts from.
5. Enter a topic and click **Generate**.

`sites.json` is created when you add your first site and is not committed. See `sites.example.json` for its format.

## API

All calls go to `api.php?type=<operation>` with a JSON body.

| Operation | Method | What it does |
|---|---|---|
| `meta` | GET | Model and configuration status |
| `sites`, `sites_save`, `sites_remove` | POST | Manage the list of target sites |
| `list` | GET | List posts for a site |
| `add`, `edit`, `delete` | POST | Manage posts by hand |
| `generate` | POST | Draft a post and image with Gemini |
| `post` | POST | Save a generated draft to the site |
