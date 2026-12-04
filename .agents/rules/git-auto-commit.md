---
trigger: always_on
---

# Git Auto-Commit and Push

Whenever you make changes to the repository:
1. Stage all non-ignored files (respecting `.gitignore`, e.g. `git add -A`).
2. Commit the staged changes with a clear, concise commit message.
3. Push the commit to `main`.
