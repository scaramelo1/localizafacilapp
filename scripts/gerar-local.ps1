# Antigo: agora tudo e feito pelo scripts\tudo.ps1 (modelo do Quilometrando: baixa Java 17 e SDK sozinho).
#   .\scripts\gerar-local.ps1 -Tipo play  = .\scripts\tudo.ps1
#   .\scripts\gerar-local.ps1 -Tipo apk   = .\scripts\tudo.ps1 -Tipo apk
param([ValidateSet('play', 'apk')][string]$Tipo = 'play', [int]$VersionCode = 0)
& (Join-Path $PSScriptRoot 'tudo.ps1') -Tipo $Tipo -VersionCode $VersionCode
exit $LASTEXITCODE
