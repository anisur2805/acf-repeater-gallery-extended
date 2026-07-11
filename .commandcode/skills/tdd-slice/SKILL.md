# Skill: TDD Slice

Build one vertical slice of the plugin test-first, keeping the full suite green.

## When to use

For every PRD slice (v0.1, v0.2, v0.3, v0.4) and any feature that maps to functional requirements.

## Steps

1. **Pick the FRs.** From `PRD.md` §5, list the FRs in the slice.
2. **Name the tests.** Use the FR ID in the test name, e.g. `test_fr_rep_1_load_returns_ordered_rows`.
3. **Write failing unit tests.** Target pure classes first. Run them; confirm they fail for the right reason.
4. **Write minimum production code.** Make the unit tests pass.
5. **Refactor.** Clean code while tests stay green.
6. **Write integration tests.** Use real WordPress + ACF save/load for lifecycle FRs.
7. **Run static gates.** PHPCS, PHPStan, ESLint.
8. **Fix issues.** Re-run tests and gates until green.
9. **Update docs.** `README.md` and `CHANGELOG.md` only describe what exists and is tested.

## Test-naming convention

```php
public function test_fr_rep_3_min_max_validation(): void {
    // Arrange
    // Act
    // Assert
}
```

## Red → Green → Refactor loop

- **Red:** test fails with a clear message.
- **Green:** smallest change that passes.
- **Refactor:** improve names, remove duplication, keep green.

## Done criteria

- [ ] Every FR in the slice has a passing test.
- [ ] Unit suite passes.
- [ ] Integration suite passes.
- [ ] PHPCS/PHPStan/ESLint pass.
- [ ] README/CHANGELOG updated for the slice.
