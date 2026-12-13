# MasterBB modernisation audit

MasterBB 1.5 retains the original phpBB 1.4.4 attribution. The presentation
pass corrected English copy, password reset instructions and table markup,
replaced the bundled banners, and moved the default web path to `/MasterBB`.

## Executive summary

Yes: this codebase can run on modern PHP with MariaDB or SQLite while retaining
its simple, period presentation and operating model. The compatibility port
targets PHP 8.4, MariaDB 11.4, and SQLite 3.

Security hardening is also feasible without redesigning the visible product,
but it is a larger and more delicate body of work than the runtime port. The
application currently must be treated as local-only and unsafe for exposure to
untrusted users.

Only fresh installations are supported. The historical database upgrade
scripts have been removed, and no MariaDB-to-SQLite data converter is offered.

## Compatibility milestone: complete

The port now:

- uses the official PHP 8.4 Apache image with MariaDB 11.4 or SQLite 3;
- replaces the removed `mysql_*` extension with a small dual-provider PDO
  adapter;
- normalises PHP opening tags so `short_open_tag` can remain disabled;
- replaces removed PHP APIs including `each()`, `split()`, `ereg()`, and
  `eregi()`;
- supplies a contained compatibility boundary for the long request arrays,
  server globals, and bare array keys expected by PHP 3/4-era code;
- replaces `register_globals` emulation with named, typed GET/POST access in
  each application entry point;
- removes obsolete migration scripts under the agreed fresh-install-only
  policy; and
- adjusts fresh-install schema and insert behaviour for MariaDB's modern
  strict defaults and supplies a purpose-built SQLite schema.

This deliberately is not yet a wholesale rewrite. The small database and
request compatibility layers keep the behavioural change reviewable while the
smoke suite protects the original workflows.

## Verification baseline

The black-box suite creates an isolated application and database, performs a
fresh web installation, and verifies:

1. administrator creation and board configuration;
2. administrator login, logout, and re-login;
3. category and forum creation;
4. user registration, login, and logout;
5. new topic and reply creation;
6. post editing and deletion;
7. private-message sending and reading; and
8. search.

The complete suite passes on PHP 8.4 and MariaDB 11.4. All PHP source files
also pass PHP 8.4 syntax checks, and the successful run produced no PHP fatal
errors, parse errors, or deprecation diagnostics.

The covered run produces no deprecations, fatal errors, or parse errors. A
later explicit log audit identified legacy undefined-variable warnings in
unselected form options; these do not break the covered workflows and remain
tracked for the final error-handling cleanup. The long-array aliases remain
temporarily for cookie code, but request keys are no longer copied into
arbitrary globals.

The negative characterization suite also passes for SQL-injection-shaped login
input, arbitrary search sort expressions, cross-user post edit/delete attempts,
unauthorized private-message access, forged private-message HTML options,
tokenless state changes, and mutation-shaped GET requests. At the Slice 6
milestone it reported two known-open deployment findings: the reusable
installer and missing baseline browser security headers. Slice 7 closes both,
and the current expanded suite reports zero known-open findings.

## Security findings

The following are the main classes of risk to address before public use. This
list is architectural triage, not a claim that every exploitable path has
already been enumerated.

### Critical

- SQL is assembled by interpolating request and stored values. Moving to PDO
  removed an obsolete driver; it did not remove SQL injection.
- Passwords use unsalted MD5 and must move to `password_hash()` and
  `password_verify()`.
- State-changing actions lack modern CSRF protection.

### High

- Output encoding is inconsistent, leaving stored and reflected XSS risk in
  posts, profiles, messages, search results, and administration pages.
- Session identifiers and session handling predate modern cryptographic and
  cookie-security requirements.
- The installer can rewrite configuration and should be made unavailable after
  installation by construction, not merely by convention.
- Authorization checks are distributed through page scripts and should be
  audited operation by operation, especially editing, deletion, private
  forums, private messages, and administration actions.

### Medium

- Input validation is inconsistent and tied to a historical filtering script.
- Error paths can disclose query text and internal database details.
- Email, URL, BBCode, and HTML handling rely on obsolete trust assumptions.
- Security headers, request-size limits, rate limits, and login throttling are
  absent.

## Recommended next phase

Preserve the existing HTML, navigation, URLs, and workflows while changing the
trust boundaries underneath them:

1. Extend the database adapter with prepared statements, then convert all
   queries reached by the smoke suite before covering the remaining admin and
   profile paths.
2. Introduce output-escaping helpers with explicit exceptions for the narrow
   legacy markup/BBCode surface.
3. Replace authentication and session primitives, including password hashing,
   cryptographically random session tokens, rotation, expiry, and secure cookie
   attributes.
4. Add CSRF tokens to every state-changing form and enforce POST-only mutation
   endpoints.
5. Continue centralising authorization checks and expand the negative tests to
   every cross-user and lower-privilege operation.
6. Disable the installer after successful setup, reduce error disclosure, and
   add baseline response headers and abuse controls.

Each step can be made behind the original presentation. The smoke suite should
remain the behavioural baseline, with focused negative security tests added
alongside each hardening change.

## Security hardening progress

The PHP 8 compatibility milestone is preserved at `PortToPhp8Complete`. The
detailed evidence and endpoint inventory now live in
[`SECURITY_AUDIT.md`](SECURITY_AUDIT.md). The agreed product and deployment
decisions are:

- remove raw user-authored HTML while retaining BBCode and smilies;
- preserve the web installer, but lock it permanently after successful setup;
- target HTTPS deployment using explicit trusted-proxy configuration; and
- preserve the 2001 presentation while modernising every trust boundary.

Progress is tracked as focused, independently verified commits:

- [x] Slice 1 — complete security inventory and executable characterization
  baseline (`SECURITY_AUDIT.md`; five known-open conditions reproduced).
- [x] Slice 2 — native prepared-statement API and complete value-bearing query
  conversion; legacy SQL escaping/filtering removed; smoke and security suites
  passing.
- [x] Slice 3 — contextual output encoding, safe URLs, and BBCode-only content;
  raw HTML is permanently disabled, administrator header/meta/footer values are
  display text, and the expanded negative suite reports four known-open
  conditions.
- [x] Slice 4 — Argon2id/`PASSWORD_DEFAULT` password hashing; one-time,
  expiring reset-token digests; random server-digested sessions with rotation,
  idle/absolute expiry and per-browser logout; modern cookie attributes; and
  explicit HTTPS/trusted-proxy handling. Fresh-install smoke and expanded
  negative authentication tests pass.
- [x] Slice 5 — a shared 256-bit CSRF token boundary for application and
  installer POSTs; automatic protection of legacy forms; token rotation with
  authenticated sessions; and confirmation or POST-only handling for former
  GET mutations. Fresh-install smoke and expanded negative suites pass, with
  intentional read-side counters, message read-state, session activity, and
  online-presence housekeeping documented separately.
- [x] Slice 6 — shared authorization predicates and an explicit operation
  matrix for anonymous users, members, forum moderators, global moderators,
  and administrators; object-bound post, profile, PM, private-forum, topic,
  and administration checks; HTTP 403 denials; and horizontal/vertical tests
  including forged forum identifiers and cross-forum moves. Fresh-install
  smoke and the expanded security suite pass.
- [x] Slice 7 — server-side installer state, a permanent post-install lock and
  read-only persistent configuration; generic browser errors with structured
  diagnostics; enforced security headers and request limits; field-specific
  and local-asset validation; bounded per-account/per-network authentication
  throttling; deployment guidance; and a final residual-risk review. Fresh
  container replacement, smoke, and security suites pass with zero known-open
  characterization findings.
- [x] SQLite provider — a fixed server-side data path, dedicated fresh-install
  schema, case-insensitive account identity, WAL mode, a busy timeout, private
  persistent storage, provider-neutral database assertions, simultaneous-client
  coverage, resumable schema/administrator installation stages, and complete
  MariaDB/SQLite smoke and security matrices.

## Deferred presentation work: themes

The existing theme system is a small database-backed presentation layer: it
controls colours, legacy font settings, table width, and four image paths
(header, new-topic, reply, and locked-reply). It is sufficient for cosmetic,
period-appropriate variants without PHP changes, but it is not a template
engine: page structure and most shared imagery remain embedded throughout the
application HTML.

Creating another theme in the current model is therefore straightforward for
palette, typography, and header/button-image changes. A substantially different
layout, responsive treatment, or component-level icon set would require a
separate, broader presentation refactor.

After the security programme, a contained theme-quality slice could centralise
theme loading, validate colours/fonts/dimensions and image paths, keep images
under an approved theme directory, and add safe clone, preview, default, and
in-use deletion behaviour. It should preserve the table-based 2001 interface;
a base stylesheet with CSS variables could remain an optional later enhancement,
not a visual rewrite.

Two period-appropriate themes are now included in each fresh installation:

- **Midnight Terminal** — charcoal and near-black tables, muted green links,
  pale monospace-friendly text, and the existing dark header/topic/reply art.
  It would read like a late-1990s technical forum while needing only theme
  values and four matching images.
- **Sepia Gazette** — parchment page and table backgrounds, dark-brown text,
  burgundy links, and a compact newspaper-style masthead. It would give the
  board a warmly archival identity without changing its layout or interactions.
  It uses the existing monochrome logo and button art.
- **Redmond95** — teal desktop background, silver controls, navy links, and
  classic system-font styling: an unashamed homage to the Windows 95 shell.
- **Hot Dog Stand** — high-contrast yellow, red, teal, and purple in the spirit
  of Windows 3.1's most gloriously questionable colour scheme.

## Conclusion

The PHP 8.4/MariaDB 11.4 runtime upgrade and the agreed seven-slice hardening
programme are complete for clean installations. The original arcane interface
and workflows remain, while their database, rendering, authentication,
session, CSRF, authorization, installation, validation, response, and abuse
boundaries now have executable regression coverage. Deployment still requires
the operational controls and accepts the residual risks documented in
`README.md` and `SECURITY_AUDIT.md`.
