export function branchesFromTicket(ticket) {
    return ticket?.github_branches ?? []
}

export function normalizeGithubBranch(b) {
    return {
        name: b.name,
        is_default: b.is_default ?? false,
        // Only an explicit false counts as "not merged"; unknown/legacy
        // (undefined or null) is treated as merged to avoid false alarms.
        merged: b.merged !== false,
        ahead_by: b.ahead_by ?? null,
        behind_by: b.behind_by ?? null,
        openPr: false,
    }
}

export function githubBranchListForDisplay(ticket) {
    return branchesFromTicket(ticket).map(normalizeGithubBranch)
}

export function isPrimaryGithubBranch(primary, branchName) {
    return primary === branchName
}

export function githubBranchBadgeColor(branch, primary) {
    // Merge status takes precedence over the primary highlight: a branch that
    // is not yet in the default branch should read amber even if it is the
    // ticket's primary/only branch.
    if (branch.openPr && !branch.merged) return 'red'
    if (!branch.merged) return 'amber'
    if (isPrimaryGithubBranch(primary, branch.name)) return 'emerald'
    return 'gray'
}

export function githubBranchBadgeTitle(branch, primary) {
    if (branch.openPr && !branch.merged) return `${branch.name} (open PR, not merged)`
    if (!branch.merged) {
        const ahead = branch.ahead_by
        return ahead
            ? `${branch.name} (not merged into default — ${ahead} commit${ahead === 1 ? '' : 's'} ahead)`
            : `${branch.name} (not merged into default)`
    }
    if (isPrimaryGithubBranch(primary, branch.name)) {
        return `${branch.name} (primary branch)`
    }
    return branch.name
}
