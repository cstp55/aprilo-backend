# PreToolUse safety guard for Aprilo HR workspace commands
# Reads hook JSON payload from stdin and blocks destructive database/git commands.

$raw = [Console]::In.ReadToEnd()
if (-not $raw) { exit 0 }

$blockedPatterns = @(
    'migrate:fresh',
    'db:wipe',
    'DROP\s+DATABASE',
    'DROP\s+TABLE',
    'git\s+push\s+.*--force',
    'git\s+reset\s+--hard',
    'Remove-Item.*-Recurse.*\\backend["'']?\s*$'
)

foreach ($pattern in $blockedPatterns) {
    if ($raw -match $pattern) {
        Write-Error "BLOCKED by Aprilo HR safety hook: command matched restricted pattern '$pattern'. Explicit human approval is required."
        exit 2
    }
}

exit 0
