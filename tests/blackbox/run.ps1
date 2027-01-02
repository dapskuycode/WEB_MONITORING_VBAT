# Runs the black-box cases against staging. Test accounts come from the DPAPI file of this Windows user.
# Usage: powershell -ExecutionPolicy Bypass -File tests\blackbox\run.ps1 [module ...]   (no module = all)
param([Parameter(ValueFromRemainingArguments = $true)][string[]]$Modules)
$accounts = @{}
foreach ($a in @(Import-Clixml "$env:USERPROFILE\.ssh\vbat-staging-uat-accounts.xml")) {
  $accounts[$a.Key] = @{ email = $a.Credential.UserName; password = $a.Credential.GetNetworkCredential().Password }
}
$env:UAT_ACCT = ($accounts | ConvertTo-Json -Compress); $env:PYTHONUTF8 = '1'
try { & python (Join-Path $PSScriptRoot 'run.py') @Modules; $code = $LASTEXITCODE } finally { Remove-Item Env:UAT_ACCT }
exit $code
