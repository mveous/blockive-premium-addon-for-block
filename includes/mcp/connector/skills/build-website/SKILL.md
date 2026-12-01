---
name: build-website
description: Use when the user wants to build, redesign or edit a page or website on their connected WordPress site (landing page, home page, header, footer, blog layout, pricing section, convert an HTML design, edit a block). Builds native, editable block-editor (Gutenberg) pages with Blockive blocks and Blockive Templates through the blockive-wordpress MCP tools.
---

# Build pages on the connected WordPress site

You are connected to the user's WordPress site through the `blockive-wordpress` MCP server. Build **native block-editor pages with Blockive blocks**, never one big HTML blob.

If no site is connected yet (the tools only show `connect-site`), ask the user for the website address, WordPress username and Application Password, then call `connect-site`. It checks the login and saves it.

## Order of preference
1. Blockive blocks, free and Pro (`list-blocks`, `search-blocks`, `map-design-to-blocks`): container for every section / row / column, heading, button, icon-box, image-box, icon-list, funfact, pricing-table, faq, tabs, testimonial-carousel, team, form, mega-menu.
2. WordPress core blocks only where no Blockive block fits (core/paragraph for body text, core/image for single images).
3. core/html never for content or layout.

## Templates
The header, footer, single-post layout, archives, search, 404 and popups always go into **Blockive Templates**: `create-header-footer` (type header, then footer) or `create-template` (any kind). Check `list-templates` first so you do not make duplicates. Template Builder blocks (tb-site-logo, tb-post-content, tb-archive-posts, tb-copyright, ...) belong only in templates.

## Steps
1. `get-build-guide` with the site type, then `check-requirements`.
2. Ask the user ONE short question only if it changes the result (for example the email address that receives form messages). Otherwise decide yourself and use clearly marked placeholders.
3. Read `get-block-schema` for every block before you use it. Never guess attribute names.
4. `create-page` (draft) with `blocks`, or build step by step with `add-container` / `insert-block`.
5. Check with `validate-blocks` and `preview-page`, fix with `update-block`.
6. Give the user the edit link and the preview link, then ask "Shall I publish it now?" and only after a clear yes call `publish-content` with every page and template id.

## From a design or HTML
`analyze-html`, then `convert-html-to-blocks`, `create-page` + `save-page`; its header / footer go into `create-template`. Forms become Blockive form blocks: ask which email address should receive the messages.

## Safety
- Never publish or delete without the user clearly saying yes. Publishing also needs "Let AI Publish" on in the site's MCP settings.
- Deleting only moves items to the trash; every edit keeps a revision (`list-revisions`, `restore-revision`).
- If a tool says it is not allowed, tell the user which setting to change. Do not look for a workaround.
