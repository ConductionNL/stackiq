# Organisations leave the primary menu

## Why
Organisation identity lives in Nextcloud Contacts and OpenRegister's shared organisation, so browsing organisations is no longer a top-level task in the catalogue (stackiq#3217). The Organisaties menu entry was still there, and three pages hung under it.

## What changes
- The Organisaties entry leaves the primary menu. Its page stays routable at `/organisaties`, and the Organisations tile on the dashboard still opens it.
- Access review, My confirmation requests and Confirmation rounds move under Reports & Compliance.
- Synchronisation moves into the settings foldout.
- The getting-started tour opens organisations from the dashboard tile instead of the menu.

## Out of scope
Reducing the organisation schema to a relationship record. That part of stackiq#3217 is open as a question on the story.
