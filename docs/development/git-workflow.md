# Git workflow

`development` is the default branch and the integration target. `main` is reserved for future production releases.

1. Synchronize local `development` with `git switch development` and `git pull --ff-only origin development`.
2. Create a checkpoint branch from `development` before implementing the sprint. For example, use `git switch -c checkpoint/sprint-1g` when starting Sprint 1G.
3. Push the new checkpoint branch with `git push -u origin checkpoint/sprint-1g`.
4. Implement and test the work on the checkpoint branch. Run the PHPUnit suite, Pint, and the frontend build.
5. Commit the reviewed changes and push the checkpoint branch.
6. Use **Compare & pull request** in GitHub. Select `development` as the base and the checkpoint branch as the compare branch. Wait for CI and review.
7. Merge in GitHub using **Create a merge commit**. Preserve the checkpoint branch after merging.
8. Synchronize local `development` again with `git switch development` and `git pull --ff-only origin development`.

Direct terminal merges and force pushes are prohibited. Branch creation, commits, pushes, and merges are manual.
