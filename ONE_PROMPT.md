# One-Prompt Build Guide

Paste the prompt below into Command Code to build any slice of the ACF Repeater & Gallery Extended plugin from the PRD.

## The prompt

```text
Build the next vertical slice of the ACF Repeater & Gallery Extended plugin according to PRD.md.

Load the Plugin Architect agent from .commandcode/agents/plugin-architect.md, then delegate to:
- @backend-engineer for PHP/ACF field types and pure logic
- @frontend-engineer for admin JS/CSS, shortcode, block, and lightbox
- @qa-engineer for test-first unit and integration tests and CI gates

Invoke these skills when relevant:
- /acf-field-type when registering or modifying ACF field types
- /tdd-slice for every functional requirement
- /wordpress-security for sanitization, escaping, nonces, and capabilities

Rules:
1. Read PRD.md first.
2. Follow the v0.1 → v0.2 → v0.3 → v0.4 slice order from PRD.md §10.
3. Do not start the next slice until the current one has passing tests and green static gates.
4. Every functional requirement in the slice must have a named, passing test.
5. Keep code clean-room: no ACF Pro source, only public ACF APIs.
6. Write or update README.md and CHANGELOG.md only for what is built and tested.

Start by planning the slice, then execute red→green→refactor for each FR.
```

## What the agent system will do

1. **Plugin Architect** reads `PRD.md`, picks the target slice, and creates a plan.
2. It delegates backend work to **@backend-engineer**.
3. It delegates frontend work to **@frontend-engineer**.
4. It delegates tests and CI gates to **@qa-engineer**.
5. It invokes **/acf-field-type**, **/tdd-slice**, and **/wordpress-security** at the right moments.
6. It reports slice status only after all tests and static gates pass.

## Quick commands

Run tests after the agent finishes:

```bash
composer test:unit
composer test:integration
composer phpcs
composer phpstan
npm run lint:js
```

(These commands will exist once the bootstrap slice is built.)
