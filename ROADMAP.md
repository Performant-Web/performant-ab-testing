# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, the two tables, `Tests`, `Pages`, `Stats::planned`, the list and the editor of `Admin\Screen`, `Rest` (create and edit), the A/B lab (§12): F1. Milestone 2: `Front\Head`, the inline script, `Count\Route`, `Counts`, class marking: F2 (classes), F3, F4. Milestone 3: `Transitions`, `Jobs`, `Purge`, the rest of `Stats`, `Verdict`, the remaining routes of `Rest`, `Status` and the status header: F5, F6, F7, F8. Milestone 4: the block (`Front\Block`, `assets/src/block.js`): the rest of F2. Milestone 5: WP-CLI, Copy diagnostics, the multisite suite, the nightly conflict run with LiteSpeed Cache, WP Super Cache, Elementor and Contact Form 7. Milestone 2's tests need a running test before `Transitions` exists: its fixture sets `status` to `running` through `Tests`. Open questions 1 to 3 touch milestones 3 and 5 only; question 4 touches milestone 2; question 5 milestone 5.

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
