# 0002 — Tests-after instead of strict red→green TDD

- **Status:** Accepted
- **Date:** 2026-07-12

## Context

`PRD.md` §0 makes strict TDD non-negotiable: a failing test written **first**, then minimum code to pass, then refactor (red→green→refactor), for every functional requirement. The project owner chose to relax this for the parity build to move faster.

## Decision

Adopt **tests-after** for new slices: write the feature, then add unit tests (pure logic, Brain Monkey) and integration tests (wp-env, where WP-touching) **before the slice is considered done**. Every slice still ends green — CI (PHPCS + PHPStan L5 + unit + integration + JS build/lint) must pass before the next slice starts.

The coverage target is unchanged: each functional requirement a slice implements has at least one passing test. Only the *ordering* (test-first vs test-after) is relaxed.

## Consequences

- Faster iteration; no red-first ceremony.
- Same final safety net — pure logic unit-tested, ACF lifecycle integration-tested, statics green.
- Risk: a feature can be briefly untested mid-slice. Mitigation: slice is not "done" (not merged, not ticked in `tasks.md`) until its tests exist and pass.
- Supersedes the PRD §0 / §8.2 TDD-ordering requirement only; all other guardrails stand.
