# DECISIONS

## The problem, in one line
Turn messy owner-supplied material into a publishable site **without inventing facts**. Everything below follows from that rule.

## Key choices
1. **Facts are data, not prose.** Sources produce rows in a `facts` table (field, value, source, verbatim quote). Copy is written *from* that table; the AI never sees raw sources when writing.
2. **A fact needs a quote.** Extraction must return a short verbatim quote. If the quote is not found in the source text, the fact is dropped. This blocks most hallucinations before they reach the page.
3. **Uncertainty becomes a question.** A `questions` table (disambiguation, conflict, blocked_source, missing) blocks generation until the owner answers or skips. "Leave it off the site" is always allowed.
4. **Conflicts are detected by code.** Phone, email, address and hours are normalised and compared. Two different values means a question showing each value and where it came from. The AI is not asked to decide.
5. **AI writes words, code writes data.** Hero, about and service copy come from Gemini. Phone, email, address, hours, prices and photos are rendered straight from facts. A post-check flags any number, email or URL in AI copy that appears in no source.
6. **Web search is a first-class, visible feature.** It uses Gemini with Google Search grounding, and runs in two places:
   - *Automatically*, to find businesses matching the name and city. The owner confirms which one is theirs, which handles same-name businesses.
   - *On demand*, from the "Web search" panel, with quick prompts (hours, prices, services). Every search is stored as a source with its cited links and the count of facts it produced, so the owner can see exactly what the web contributed.
   Search output goes through the same quote check and conflict detection as any other source. Grounding cannot be combined with JSON mode, so those calls request JSON in the prompt and parse defensively.
7. **Conflict handling is deliberately forgiving.** Addresses/hours that merely differ in formatting are treated as the same; phone/email can be kept as "both are right"; the same item priced differently by two sources raises a question, and identical prices are de-duplicated. A page that opens but yields no verifiable facts (typical for login walls) is treated as blocked.
8. **Blocked sites degrade gracefully.** We never bypass blocking. We use public og/JSON-LD tags if present; otherwise the owner is asked to paste the text or skip.
8. **SSRF guard.** Fetches accept only public IPs, and redirects are re-validated each hop.
9. **Synchronous pipeline, Blade + Tailwind, no auth.** Easy to run and demo. The editor sits behind an unguessable 32-character token URL. Published sites render server-side from MySQL at `/s/{slug}`.
10. **Live preview in the editor.** Owners edit on the left and see the real site on the right (desktop/phone width), so the feedback loop is instant.
11. **UI direction.** An immersive dark landing page; a calm light editor; each generated site gets its own accent colour derived from the business name (a hash, not an invented fact). Motion respects `prefers-reduced-motion`.

## Edge cases and how they are handled
| Case | Behaviour |
|---|---|
| Several businesses with the same name | Candidates listed (name, address, site); owner picks one or "none of these" |
| Two phone numbers / addresses / hours | Conflict question with each value and source; pick, type another, or omit |
| Instagram / Facebook / Google block scraping | Source marked blocked; public preview tags used if readable; otherwise owner pastes text |
| Scanned PDF or photo of a price list | Read with Gemini vision |
| No contact info, address or services | Owner is asked; never filled in by AI |
| Search returns nothing or the wrong business | Recorded as a source with zero facts; nothing is added |
| Model/API failure | Error shown with a retry button; no half-written site |

## What I cut (and why)
- **Accounts and dashboards.** Token links are enough for a demo and keep the focus on the core problem.
- **Queue and live progress.** Runs synchronously (up to about a minute). A queue is the first thing to add.
- **Headless-browser scraping.** Deliberately skipped: fragile, and it works against sites that block bots.
- **Google Places API.** Would give verified listing data, but needs a billing-enabled key.
- **Automated tests.** I tested by hand with fictional and real businesses instead.
- **Business-name sanity check across sources.** A source about a *different* business is filtered only by the extraction prompt and the quote check.
- **Persistent photo storage in production.** Railway's disk is temporary, so uploads need a volume or object storage.

## What's next
1. Queue + streaming progress; unit tests for conflict and disambiguation logic.
2. Google Places for the listing link; per-field confidence scores.
3. Show the source quote beside every sentence on the published page.
4. Accounts, themes, section reorder, version history and undo.
5. Custom domains and SEO (sitemap, schema.org LocalBusiness generated from facts).

## Testing notes
Tested with a fictional business (two files with conflicting phone numbers, prices, hours) to check that the right questions appear, and with real businesses to check blocked sources, same-name outlets and web search.
