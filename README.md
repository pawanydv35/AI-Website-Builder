# AI Builds My Website
 
**Give it whatever a business owner already has. Get a ready-to-publish website, with no made-up facts.**
 
A small business owner usually has their details scattered: a Google listing, an Instagram page, a PDF menu, a price list, a few photos. This app reads all of that, searches the web for more, asks the owner about anything it is unsure of, and turns the result into a website they can edit and publish at a public link.
 
**Stack:** Laravel · MySQL · Gemini AI (free key) · Blade + Tailwind
**Demo video:** `<paste link here>` · **Design decisions:** [DECISIONS.md](DECISIONS.md)
 
---
 
## The problem
 
Asking an AI to "build a website for this business" is easy. Getting one you can trust is hard. Language models fill gaps with confident guesses: a plausible phone number, an invented opening time, a made-up "family-owned since 1998". On a real business website, a wrong phone number or price is worse than no website.
 
So the goal of this project is not just generation. It is **generation that never invents facts**. If the app does not know something, it asks.
 
## The idea
 
The app separates **knowing** from **writing**.
 
1. **Knowing:** every claim about the business is stored as a *fact* with its source and a word-for-word quote from that source.
2. **Deciding:** when facts are missing, conflicting, or about the wrong business, the app turns that into a *question* for the owner. Plain code detects these cases, not the AI.
3. **Writing:** only after the questions are answered does the AI write, and it sees only the confirmed facts.
 
Details that must be exact (phone, email, address, hours, prices, photos) are never written by the AI at all. They are placed on the page directly from the confirmed facts.
 
---
 
## What the user can do
 
- Enter a **business name and city**, then optionally add a **Google Business listing**, **website and social links**, and **files** (PDF, price list, photos).
- See the app **read the sources** and **search the web**.
- **Answer questions** when the app is unsure.
- **Generate** the site, then **edit any section by hand** or **regenerate one section** (optionally with an instruction like "make it more formal").
- Watch a **live preview** (desktop or phone width) while editing.
- **Publish** to a public URL.
- Open **"Where this came from"** to see every source read and every fact used.
- Run extra **web searches** on demand (hours, menu and prices, services).
 
Everything is saved in MySQL.
 
---
 
## How it works
 
```
 Input ──► Read sources ──► Extract facts ──► Web search ──► Ask the owner ──► Write ──► Edit ──► Publish
 name,      links, files,     each fact has     find the        conflicts,       from        live      public
 links,     blocked sites     a verbatim        right           gaps, blocked    confirmed   preview   URL
 files      handled           quote             business        sources          facts only
```
 
### 1. Reading sources
Each link or file becomes a *source*. Links are fetched by the server (only public addresses are allowed). PDFs and text files are parsed. Photos and scanned PDFs are read by Gemini's vision model. If a site refuses access, shows a login or consent page, or has no readable content, the source is marked **blocked** and the owner is asked to paste the text instead. The app never tries to bypass blocking.
 
### 2. Extracting facts, with proof
For each source, Gemini lists facts (phone, email, address, hours, services, prices, social links, short descriptions) and must give a **short verbatim quote** for each. The app then checks that the quote really appears in the source. **A fact without a real quote is thrown away.** This removes most hallucinations before they can reach the site.
 
### 3. Searching the web
The app uses Gemini with Google Search to find businesses that match the name and city. The owner confirms which one is theirs. Owners can also search on demand from the **Web search** panel. Every search is saved with its cited links and the number of facts it produced. Search results go through the same quote check as any other source.
 
### 4. Asking the owner
Plain code compares the facts and creates questions. Generation is **blocked until every question is answered or skipped**:
 
| Situation | Question |
|---|---|
| Several businesses share the name | "Which one is yours?" with name, address and website for each, or "none of these" |
| Two phone numbers, emails, addresses or hours | Shows each value and its source. Pick one, type another, leave it off, or keep both (phone and email) |
| Same item, different prices | "Which price is right?" per item. Identical prices are de-duplicated |
| A link is blocked, or opens but has no usable facts | "Paste the text from it, or skip" |
| No contact details, address or services | "What should we show?" |
 
Small formatting differences, such as "24 Main Market" versus "24, Main Mkt", are not treated as conflicts.
 
### 5. Writing the site
The AI writes the headline, the about text and the service descriptions, using only the confirmed facts. It is told not to invent numbers, years, awards, testimonials or guarantees. Afterwards, a check flags any number, email or URL in the AI text that is in none of the sources, and shows a warning in the editor.
 
The contact block, pricing list, opening hours and gallery are built straight from the facts, with no AI wording.
 
### 6. Editing and publishing
Each section has its own edit form and a **Regenerate section** button. Regenerating a data section (contact, pricing, gallery) simply rebuilds it from the facts. Publishing creates a public page at `/s/{slug}`, rendered from the database. Each generated site gets its own accent colour, derived from the business name.
 
---
 
## How it avoids inventing things (summary)
 
- A fact is kept only if its quote exists in the source.
- The writing step sees only the confirmed fact list.
- Phone, email, address, hours, prices and photos are not AI-written.
- Unsupported numbers, emails and URLs in AI text are flagged.
- Anything unclear becomes a question, and "leave it off the site" is always an option.
 
---
 
## Edge cases handled
 
- **Several businesses with the same name:** candidate list and a confirmation question.
- **Sources that disagree:** a conflict question showing each value and its source; the owner decides.
- **Social sites that block scraping:** marked blocked or partial; the owner pastes the text or skips.
- **Scanned PDFs and photos of price lists:** read with vision AI.
- **Missing essentials:** asked, never guessed.
- **Unsafe URLs:** private-network addresses are rejected, including on redirects.
- **AI errors or quota limits:** shown with a retry button; no half-written site.
 
---
 
## Data model (MySQL)
 
| Table | What it stores |
|---|---|
| `projects` | Business name, city, links, status, private edit token, public slug |
| `sources` | Every link, file, web search and pasted text, with status and notes |
| `facts` | One value per row: field, source, verbatim quote, status (`active`, `conflict`, `rejected`) |
| `questions` | Questions for the owner: `disambiguation`, `conflict`, `blocked_source`, `missing` |
| `sections` | The generated site: hero, about, services, pricing, gallery, contact |
 
## Code map
 
```
app/Services/Pipeline.php          the core: read, extract, search, conflicts, questions, generate
app/Services/SourceFetcher.php     safe fetching, block detection, file reading
app/Services/Gemini.php            Gemini client (JSON mode, search grounding)
app/Http/Controllers/              forms, sections, publish, web search
resources/views/                   home, editor with live preview, public site
database/migrations/               the five tables
```
 
---
 
## Run it
 
Needs PHP 8.2+, Composer and MySQL (on Windows, Laragon installs all three).
 
```bash
composer create-project laravel/laravel sitebuilder && cd sitebuilder
composer require smalot/pdfparser
# copy this repo's app/, config/, database/, resources/, routes/, public/ into the project
cp .env.example .env && php artisan key:generate
```
 
In `.env`, set your MySQL details and a **free Gemini key** from <https://aistudio.google.com/apikey>:
 
```
GEMINI_API_KEY=your_key_here
GEMINI_MODEL=gemini-3.5-flash-lite
```
 
```bash
php artisan migrate && php artisan storage:link && php artisan serve
```
 
Open <http://localhost:8000>. No API keys are stored in the repo; `.env` is git-ignored and `.env.example` has blank values.
 
**Deploying:** the repo includes a `Dockerfile` that works on Railway. Add a MySQL service, set the same variables plus `APP_KEY`, and generate a domain.
 
**Common fixes:** model error (`404 ... no longer available`) means changing `GEMINI_MODEL`; `429` means the free quota is used up, so wait a minute; after editing `.env` run `php artisan config:clear`; after editing views run `php artisan view:clear`.
 
---
 
## Try it with real businesses
 
- **Karim's, Delhi:** a multi-outlet restaurant. Shows the "which one is yours?" question and web search; directories may disagree on phone numbers.
- **Blue Tokai Coffee Roasters, Delhi (Khan Market):** many outlets with one name, plus an Instagram link that blocks readers and triggers the paste-in flow.
 
## Limitations
 
- No user accounts: the editor is protected only by an unguessable link, so anyone who has it can edit.
- The pipeline runs in one request (up to about a minute); there is no queue or live progress yet.
- Web search quality depends on Gemini's search and free-tier quotas.
- Uploaded photos need persistent storage in production.
- No automated tests yet; behaviour was checked by hand.
 
See [DECISIONS.md](DECISIONS.md) for what was cut and what comes next.
