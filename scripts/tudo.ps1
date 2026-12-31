# Faz TUDO do app Localiza Facil no PC (Windows), no modelo do Quilometrando/Empregai:
#   1. git pull (pega o codigo novo do GitHub)
#   2. confere o Node e roda npm install so quando o package.json muda (com novas tentativas)
#   3. acha o Java 17 (o que o React Native pede) e o SDK do Android; o que faltar ele baixa em ..\android-ferramentas
#      (Java 17, plataforma 37, build-tools, NDK, CMake 3.31) - nao precisa abrir o Android Studio
#   4. gera o .aab da Play assinado com a chave do EAS (credentials.json) e copia para saida\
#   5. mostra o que fazer no Play Console
#
# Primeira vez neste PC: a chave do app (credentials.json + credentials\android\keystore.jks). Se nao tiver:
#   npx eas credentials -p android  ->  production -> credentials.json -> Download credentials from EAS to credentials.json
#
# Uso:
#   .\scripts\tudo.ps1                 -> .aab da Play (padrao)
#   .\scripts\tudo.ps1 -Tipo apk       -> APK de teste (instala pelo cabo se houver celular ligado)
#   .\scripts\tudo.ps1 -ComTestes      -> confere os tipos (tsc) antes
#   .\scripts\tudo.ps1 -Impressao      -> so mostra a impressao digital SHA-256 da chave (assetlinks.json, passo 109)
#   .\scripts\tudo.ps1 -VersionCode 21 -> forca o numero da versao no Android
param(
  [ValidateSet('play', 'apk')][string]$Tipo = 'play',
  [switch]$ComTestes,
  [switch]$Impressao,
  [int]$VersionCode = 0
)
$ErrorActionPreference = 'Continue'
$ProgressPreference = 'SilentlyContinue'
$raiz = Split-Path -Parent $PSScriptRoot
Set-Location $raiz
$PACOTE = 'br.com.fsadesigner.achafacil'
$ULTIMO_NA_PLAY = 19                      # versionCode da 1.19.0 (25/11); o proximo tem que ser maior
$JAVA_VERSAO = 17                         # React Native 0.88 e expo-modules pedem jvmToolchain(17)
$CMAKE_VERSAO = '3.31.6'                  # o CMake padrao (3.22) nao aceita caminho longo (gesture-handler)
$NDK_VERSAO = '27.1.12297006'             # o do React Native 0.88
$FERRAMENTAS = Join-Path (Split-Path -Parent $raiz) 'android-ferramentas'

function Parar([string]$msg) { Write-Host ''; Write-Host "ERRO: $msg" -ForegroundColor Red; exit 1 }
function Titulo([string]$t) { Write-Host ''; Write-Host "=== $t ===" -ForegroundColor Cyan }

function Puxar {
  git pull --ff-only
  if ($LASTEXITCODE -ne 0) { Parar 'git pull falhou. Se voce mudou arquivos aqui no PC, rode: git status  (e me mande o que aparecer).' }
}

function Baixar([string]$url, [string]$arquivo) {
  Write-Host "Baixando $url"
  Invoke-WebRequest -Uri $url -OutFile $arquivo -UseBasicParsing
  if (-not (Test-Path $arquivo) -or (Get-Item $arquivo).Length -lt 1000000) { Parar "Nao consegui baixar $url. Confira a internet e rode de novo." }
}

# Versao principal de um Java (17, 21...) ou 0 se nao der para ler
function VersaoJava([string]$pasta) {
  try {
    $saida = (& "$pasta\bin\java.exe" -version 2>&1 | Out-String)
    if ($saida -match 'version "(\d+)') { return [int]$Matches[1] }
  } catch { }
  return 0
}

# ---------- Java e SDK: os que ja existem no PC, ou baixados (sem Android Studio) ----------
function AcharJavaESdk {
  $java = $null
  $candidatos = @($env:JAVA_HOME, "$FERRAMENTAS\jdk$JAVA_VERSAO")
  foreach ($base in @("$env:ProgramFiles\Eclipse Adoptium", "$env:ProgramFiles\Java", "$env:ProgramFiles\Microsoft", "$env:ProgramFiles\Zulu")) {
    $candidatos += (Get-ChildItem $base -Directory -Filter "*$JAVA_VERSAO*" -ErrorAction SilentlyContinue | ForEach-Object { $_.FullName })
  }
  foreach ($j in $candidatos) {
    if ($j -and (Test-Path "$j\bin\java.exe") -and (VersaoJava $j) -eq $JAVA_VERSAO) { $java = $j; break }
  }
  if (-not $java) {
    Titulo "Baixando o Java $JAVA_VERSAO (so na primeira vez, ~190 MB)"
    New-Item -ItemType Directory -Force $FERRAMENTAS | Out-Null
    $zip = "$FERRAMENTAS\jdk$JAVA_VERSAO.zip"
    $tmp = "$FERRAMENTAS\jdk$JAVA_VERSAO-tmp"
    Baixar "https://api.adoptium.net/v3/binary/latest/$JAVA_VERSAO/ga/windows/x64/jdk/hotspot/normal/eclipse" $zip
    if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
    Expand-Archive $zip $tmp -Force
    $interno = Get-ChildItem $tmp -Directory | Select-Object -First 1
    if (Test-Path "$FERRAMENTAS\jdk$JAVA_VERSAO") { Remove-Item "$FERRAMENTAS\jdk$JAVA_VERSAO" -Recurse -Force }
    Move-Item $interno.FullName "$FERRAMENTAS\jdk$JAVA_VERSAO"
    Remove-Item $tmp, $zip -Recurse -Force
    $java = "$FERRAMENTAS\jdk$JAVA_VERSAO"
    if ((VersaoJava $java) -ne $JAVA_VERSAO) { Parar "Baixei o Java mas ele nao respondeu como versao $JAVA_VERSAO ($java). Me mande o que apareceu acima." }
  }
  $env:JAVA_HOME = $java

  # SDK
  $sdk = $null
  foreach ($s in @($env:ANDROID_HOME, "$FERRAMENTAS\sdk", "$env:LOCALAPPDATA\Android\Sdk")) {
    if ($s -and (Test-Path "$s\platforms")) { $sdk = $s; break }
  }
  if (-not $sdk) { $sdk = "$FERRAMENTAS\sdk"; New-Item -ItemType Directory -Force "$sdk\platforms" | Out-Null }
  $env:ANDROID_HOME = $sdk
  $env:ANDROID_SDK_ROOT = $sdk
  $env:Path = "$env:JAVA_HOME\bin;$sdk\platform-tools;$env:Path"

  # pacotes que o app precisa (nomes com "/"; no sdkmanager antigo viram ";")
  $faltam = @()
  if (-not (Test-Path "$sdk\platform-tools\adb.exe")) { $faltam += 'platform-tools' }
  if (-not ((Test-Path "$sdk\platforms\android-37.0") -or (Test-Path "$sdk\platforms\android-37"))) { $faltam += 'platforms/android-37.0' }
  if (-not (Test-Path "$sdk\build-tools\37.0.0")) { $faltam += 'build-tools/37.0.0' }
  if (-not (Test-Path "$sdk\ndk\$NDK_VERSAO")) { $faltam += "ndk/$NDK_VERSAO" }
  if (-not (AcharCmake $sdk)) { $faltam += "cmake/$CMAKE_VERSAO" }
  if ($faltam.Count -gt 0 -or -not (Test-Path "$sdk\licenses\android-sdk-license")) {
    # sdkmanager: o do SDK (qualquer versao), ou baixa um so para o script
    $sdkmanager = Get-ChildItem "$sdk\cmdline-tools\*\bin\sdkmanager.bat" -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty FullName
    if (-not $sdkmanager) { $sdkmanager = "$FERRAMENTAS\cmdline-tools\latest\bin\sdkmanager.bat" }
    if (-not (Test-Path $sdkmanager)) {
      Titulo 'Baixando o sdkmanager do Google (so na primeira vez, ~150 MB)'
      New-Item -ItemType Directory -Force "$FERRAMENTAS\cmdline-tools" | Out-Null
      $zip = "$FERRAMENTAS\cmdline-tools.zip"
      Baixar 'https://dl.google.com/android/repository/commandlinetools-win-17093898_latest.zip' $zip
      if (Test-Path "$FERRAMENTAS\cmdline-tools\latest") { Remove-Item "$FERRAMENTAS\cmdline-tools\latest" -Recurse -Force }
      Expand-Archive $zip "$FERRAMENTAS\cmdline-tools" -Force
      Rename-Item "$FERRAMENTAS\cmdline-tools\cmdline-tools" 'latest'
      Remove-Item $zip -Force
    }
    # Licencas do SDK (o mesmo que responder "y" no sdkmanager): sem elas o Gradle nao baixa nada sozinho.
    New-Item -ItemType Directory -Force "$sdk\licenses" | Out-Null
    $lic = @('24333f8a63b6825ea9c5514f83c2829b004d1fee', 'd56f5187479451eabf01fb78af6dfcb131a6481e', '8933bad161af4178b1185d1a37fbf41ea5269c55',
             'efa68a6b3c661d18699d5c026771d5911cdc2f83', '9002c006f4b8d9a16e715a9fa4df30ddb8abf9d9')
    $arqLic = "$sdk\licenses\android-sdk-license"
    $jaTem = if (Test-Path $arqLic) { Get-Content $arqLic } else { @() }
    (@($jaTem) + $lic | Where-Object { $_ } | Select-Object -Unique) | Set-Content $arqLic -Encoding ASCII
    if ($faltam.Count -gt 0) {
      Titulo "Instalando no SDK (so na primeira vez, o NDK tem ~1 GB): $($faltam -join ', ')"
      # O sdkmanager novo (cmdline-tools 24+) e so um repasse para o android.exe e o cmd parte "platforms;android-37.0" no ";".
      # Por isso chama o android.exe direto (pacotes com "/"); no sdkmanager antigo (Java) o nome com ";" funciona.
      $androidExe = Join-Path (Split-Path -Parent $sdkmanager) 'android.exe'
      if (Test-Path $androidExe) {
        & $androidExe --no-metrics "--sdk=$sdk" sdk install @faltam
      } else {
        $sim = ('y' + [Environment]::NewLine) * 30
        $sim | & $sdkmanager --sdk_root="$sdk" --licenses | Out-Null
        & $sdkmanager --sdk_root="$sdk" @($faltam | ForEach-Object { $_ -replace '/', ';' })
      }
    }
  }
  if (-not ((Test-Path "$sdk\platforms\android-37.0") -or (Test-Path "$sdk\platforms\android-37"))) { Parar "Nao consegui instalar a plataforma Android 37 em $sdk. Confira a internet e rode de novo." }
  if (-not (Test-Path "$sdk\ndk\$NDK_VERSAO")) { Parar "Nao consegui instalar o NDK $NDK_VERSAO em $sdk. Confira a internet e o espaco no disco e rode de novo." }
  $script:CMAKE = AcharCmake $sdk
  if (-not $script:CMAKE) { Parar "Nao consegui instalar o CMake $CMAKE_VERSAO em $sdk. Confira a internet e rode de novo." }
  Write-Host "Java:  $env:JAVA_HOME"
  Write-Host "SDK:   $sdk"
  Write-Host "CMake: $(Split-Path -Leaf $script:CMAKE)"
}

# CMake 3.31 ou mais novo dentro do SDK (com ninja), ou $null
function AcharCmake([string]$sdk) {
  $c = Get-ChildItem "$sdk\cmake" -Directory -ErrorAction SilentlyContinue |
    Where-Object { $_.Name -match '^\d+\.\d+(\.\d+)?$' -and [version]$_.Name -ge [version]'3.31' -and (Test-Path "$($_.FullName)\bin\ninja.exe") } |
    Sort-Object { [version]$_.Name } -Descending | Select-Object -First 1
  if ($c) { return $c.FullName } else { return $null }
}


function MostrarImpressao {
  if (-not (Test-Path 'credentials.json')) { return }
  $k = (Get-Content 'credentials.json' -Raw | ConvertFrom-Json).android.keystore
  $kt = "$env:JAVA_HOME\bin\keytool.exe"
  if (-not (Test-Path $kt)) { return }
  $saida = & $kt -list -v -keystore $k.keystorePath -storepass $k.keystorePassword -alias $k.keyAlias 2>$null | Out-String
  if ($saida -match 'SHA256:\s*([0-9A-F:]{95})') {
    Write-Host "Impressao digital SHA-256 da chave de UPLOAD (desta chave): $($Matches[1])" -ForegroundColor Green
    Write-Host 'Para o assetlinks.json falta tambem a da chave de ASSINATURA DO APP: Play Console > Integridade do app > Assinatura de apps.'
  }
}

function InstalarSeTiverCabo([string]$apk) {
  $adb = "$env:ANDROID_HOME\platform-tools\adb.exe"
  if (-not (Test-Path $adb)) { return }
  $lista = & $adb devices 2>$null | Select-String -Pattern "\tdevice$"
  if (-not $lista) { return }
  Titulo 'Celular no cabo: instalando direto'
  & $adb install -r $apk
  if ($LASTEXITCODE -eq 0) { & $adb shell monkey -p $PACOTE -c android.intent.category.LAUNCHER 1 | Out-Null }
  else { Write-Host 'Nao instalou pelo cabo. Se disser INSTALL_FAILED_UPDATE_INCOMPATIBLE, o app do celular veio da Play (assinatura do Google): desinstale antes.' -ForegroundColor Yellow }
}

# ---------- chave de assinatura (a mesma do EAS, senao a Play recusa o .aab) ----------
if (-not (Test-Path 'credentials.json') -or -not (Test-Path 'credentials\android\keystore.jks')) {
  Write-Host ''
  Write-Host 'Falta a CHAVE do app neste PC (credentials.json e credentials\android\keystore.jks).' -ForegroundColor Yellow
  Write-Host 'Copie do PC antigo (pasta do localizafacilapp) ou baixe do EAS:'
  Write-Host '  npx eas credentials -p android'
  Write-Host '  -> production -> credentials.json: Upload/Download -> Download credentials from EAS to credentials.json'
  Write-Host 'e rode .\scripts\tudo.ps1 de novo.'
  Parar 'Sem a chave do app.'
}
if ($Impressao) { AcharJavaESdk; MostrarImpressao; exit 0 }

if (($env:OneDrive -and $raiz.StartsWith($env:OneDrive)) -or ($env:OneDriveConsumer -and $raiz.StartsWith($env:OneDriveConsumer))) {
  Write-Host "ATENCAO: a pasta $raiz esta dentro do OneDrive. Isso trava arquivos; o ideal e D:\localizafacilapp." -ForegroundColor Yellow
}
$longos = (Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Control\FileSystem' -Name LongPathsEnabled -ErrorAction SilentlyContinue).LongPathsEnabled
if ($longos -ne 1) {
  Parar "O Windows esta com caminhos longos desligados. Abra o PowerShell COMO ADMINISTRADOR, rode:  New-ItemProperty -Path 'HKLM:\SYSTEM\CurrentControlSet\Control\FileSystem' -Name LongPathsEnabled -Value 1 -PropertyType DWORD -Force  , reinicie o PC e rode este script de novo."
}

# ================================================================ 1. codigo novo
Titulo 'Pegando o codigo novo do GitHub'
Puxar

# ================================================================ 2. Node e pacotes
Titulo 'Conferindo o Node'
$versaoNode = (node -v) 2>$null
if (-not $versaoNode) { $versaoNode = 'v0' }
$maior = [int]($versaoNode.TrimStart('v').Split('.')[0])
if ($maior -lt 20) {
  Write-Host "Seu Node e $versaoNode; o Expo 58 precisa do 20 ou mais. Instalando o Node LTS..." -ForegroundColor Yellow
  winget install -e --id OpenJS.NodeJS.LTS --accept-source-agreements --accept-package-agreements
  Parar 'Node instalado. Feche e abra o PowerShell de novo e rode .\scripts\tudo.ps1 outra vez.'
}
if ($maior % 2 -eq 1) { Write-Host "ATENCAO: Node $versaoNode e versao de teste (impar). Se o build quebrar, instale o LTS: winget install -e --id OpenJS.NodeJS.LTS" -ForegroundColor Yellow }
Write-Host "Node $versaoNode"

$marca = 'node_modules\.instalado-de'
$pacoteAtual = (Get-FileHash 'package.json').Hash
if (-not (Test-Path $marca) -or (Get-Content $marca -ErrorAction SilentlyContinue) -ne $pacoteAtual) {
  Titulo 'Instalando pacotes (npm install)'
  $env:npm_config_fetch_retries = '6'
  $env:npm_config_fetch_retry_mintimeout = '20000'
  $env:npm_config_fetch_retry_maxtimeout = '120000'
  $env:npm_config_maxsockets = '4'
  $instalou = $false
  for ($tentativa = 1; $tentativa -le 3 -and -not $instalou; $tentativa++) {
    if ($tentativa -gt 1) { Write-Host "Tentando de novo ($tentativa de 3) em 15 segundos..." -ForegroundColor Yellow; Start-Sleep -Seconds 15 }
    npm install --no-audit --no-fund
    $instalou = $LASTEXITCODE -eq 0
  }
  if (-not $instalou) { Parar 'npm install falhou 3 vezes. Confira a internet e rode de novo. Me mande as ultimas linhas se continuar.' }
  Set-Content $marca $pacoteAtual
} else { Write-Host 'Pacotes em dia.' }

if ($ComTestes) {
  Titulo 'Conferindo os tipos (tsc)'
  npx tsc --noEmit
  if ($LASTEXITCODE -ne 0) { Parar 'O tsc achou erros. Me mande o que apareceu acima.' }
}

# ================================================================ 3. Java e SDK
AcharJavaESdk

# ================================================================ 4. numero da versao
# a Play so aceita numero maior que o ultimo enviado: o maior entre $ULTIMO_NA_PLAY e os arquivos ja gerados
if ($VersionCode -le 0) {
  $ultimo = $ULTIMO_NA_PLAY
  @('saida', '..\acha-facil\saida') | ForEach-Object { Get-ChildItem $_ -Filter '*-*.aab' -ErrorAction SilentlyContinue } | ForEach-Object {
    if ($_.BaseName -match '-(\d+)$') { $n = [int]$Matches[1]; if ($n -gt $ultimo) { $ultimo = $n } }
  }
  $VersionCode = $ultimo + 1
}
$versao = (Get-Content 'app.json' -Raw | ConvertFrom-Json).expo.version
Write-Host "Versao $versao, numero $VersionCode, tipo $Tipo"

# passo 109: os links do site so abrem no app se o assetlinks.json estiver no ar ANTES de instalarem a versao nova
if ($Tipo -eq 'play') {
  try { $al = Invoke-WebRequest 'https://localizafacilapp.com.br/.well-known/assetlinks.json' -UseBasicParsing -TimeoutSec 15 } catch { $al = $null }
  if (-not $al -or $al.Content -notmatch $PACOTE) {
    Write-Host 'LEMBRETE: o site ainda nao tem o assetlinks.json (passo 109). O .aab vai ser gerado agora (espere o PRONTO), mas so publique na Play depois que ele estiver no ar.' -ForegroundColor Yellow
  }
}

$ramGB = [math]::Round((Get-CimInstance Win32_ComputerSystem).TotalPhysicalMemory / 1GB)
if ($ramGB -ge 12)    { $xmx = 4096; $kotlin = 2048; $workers = 2; $nodeMem = 4096 }
elseif ($ramGB -ge 8) { $xmx = 3072; $kotlin = 1536; $workers = 2; $nodeMem = 3072 }
else                  { $xmx = 2048; $kotlin = 1024; $workers = 1; $nodeMem = 2048 }
Write-Host "Memoria do PC: $ramGB GB (Gradle $xmx MB, Node $nodeMem MB)"
# 31/12: compiladores C++ (clang) ao mesmo tempo. O ninja abre um por nucleo do processador, sem olhar a memoria, e o
# clang cai no meio ("frontend command failed due to signal"). O --max-workers do Gradle nao vale para ele.
if ($ramGB -ge 28) { $clang = 4 } elseif ($ramGB -ge 12) { $clang = 2 } else { $clang = 1 }
$ramLivre = [math]::Round((Get-CimInstance Win32_OperatingSystem).FreePhysicalMemory / 1MB, 1)
Write-Host "Memoria livre agora: $ramLivre GB; compiladores C++ ao mesmo tempo: $clang"
if ($ramLivre -lt 4) { Write-Host 'ATENCAO: pouca memoria livre. Feche o navegador, o emulador e o Android Studio.' -ForegroundColor Yellow }
$livre = [math]::Round((Get-PSDrive ($raiz.Substring(0, 1))).Free / 1GB)
Write-Host "Espaco livre no disco: $livre GB"
if ($livre -lt 15) { Write-Host 'ATENCAO: pouco espaco. O build precisa de uns 15 GB livres.' -ForegroundColor Yellow }

# para o Gradle e o Kotlin de um build anterior (seguram a pasta android: "EBUSY")
if (Test-Path 'android\gradlew.bat') { Push-Location android; cmd /c "gradlew.bat --stop >nul 2>&1"; Pop-Location }
Get-CimInstance Win32_Process -Filter "Name = 'java.exe'" -ErrorAction SilentlyContinue |
  Where-Object { $_.CommandLine -match 'GradleDaemon|KotlinCompileDaemon|GradleWorkerMain' } |
  ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
Start-Sleep -Seconds 2
if (Test-Path 'android') {
  cmd /c 'rmdir /s /q android' 2>$null
  if (Test-Path 'android') { Parar 'Nao consegui apagar a pasta android (feche o Android Studio, o emulador e o VS Code, ou reinicie o PC) e rode de novo.' }
}

# ================================================================ 5. projeto Android e build
Titulo 'Montando o projeto Android (expo prebuild)'
if ($Tipo -eq 'play') { $env:APP_LOJA = 'play' } else { Remove-Item Env:APP_LOJA -ErrorAction SilentlyContinue }
$env:ACHAFACIL_VERSION_CODE = "$VersionCode"
$env:EXPO_NO_GIT_STATUS = '1'
$guardados = @{}
foreach ($a in @('package.json', 'tsconfig.json')) { $guardados[$a] = [System.IO.File]::ReadAllText((Join-Path $raiz $a)) }
npx expo prebuild -p android --clean --no-install
$codigoPrebuild = $LASTEXITCODE
foreach ($a in $guardados.Keys) { [System.IO.File]::WriteAllText((Join-Path $raiz $a), $guardados[$a]) }
if ($codigoPrebuild -ne 0) { Parar 'expo prebuild falhou. Me mande o que apareceu acima.' }

"sdk.dir=$($env:ANDROID_HOME -replace '\\', '/')`ncmake.dir=$($script:CMAKE -replace '\\', '/')" | Set-Content 'android\local.properties' -Encoding ASCII
Add-Content 'android\gradle.properties' @"

# scripts/tudo.ps1
reactNativeArchitectures=armeabi-v7a,arm64-v8a
org.gradle.jvmargs=-Xmx${xmx}m -XX:MaxMetaspaceSize=1024m -Dfile.encoding=UTF-8
kotlin.daemon.jvmargs=-Xmx${kotlin}m
org.gradle.daemon=false
org.gradle.parallel=false
org.gradle.caching=false
org.gradle.java.installations.auto-download=false
"@

# limite dos compiladores C++: vai no comeco do build.gradle da raiz, antes de os modulos serem configurados
$limite = @'
// scripts/tudo.ps1: limita os compiladores C++ ao mesmo tempo (falta de memoria)
subprojects { p ->
  ['com.android.application', 'com.android.library'].each { id ->
    p.plugins.withId(id) {
      try {
        p.extensions.getByName('android').defaultConfig.externalNativeBuild.cmake.arguments(
          '-DCMAKE_JOB_POOLS=leve=NUMERO', '-DCMAKE_JOB_POOL_COMPILE=leve', '-DCMAKE_JOB_POOL_LINK=leve')
      } catch (Throwable e) { println "Aviso: sem limite de compiladores em ${p.name}: ${e.message}" }
    }
  }
}

'@
$bg = Join-Path $raiz 'android\build.gradle'
[System.IO.File]::WriteAllText($bg, $limite.Replace('NUMERO', "$clang") + [System.IO.File]::ReadAllText($bg))

Titulo 'Gerando o app (pode levar 30 a 60 minutos; feche o navegador para sobrar memoria)'
New-Item -ItemType Directory -Force -Path 'saida' | Out-Null
$log = Join-Path $raiz 'saida\build-log.txt'
$tarefa = if ($Tipo -eq 'play') { 'bundleRelease' } else { 'assembleRelease' }
$env:NODE_OPTIONS = "--max-old-space-size=$nodeMem"
Push-Location android
$jh = $env:JAVA_HOME
$ok = $false
for ($vez = 1; $vez -le 3 -and -not $ok; $vez++) {
  cmd /c "gradlew.bat $tarefa --no-daemon --console=plain --max-workers=$workers `"-Porg.gradle.java.installations.paths=$jh`" 2>&1" | Tee-Object -FilePath $log
  $ok = $LASTEXITCODE -eq 0
  if ($ok) { break }
  # compilador que caiu (memoria): tentar de novo continua de onde parou. Erro de codigo nao melhora repetindo.
  $caiu = Select-String -Path $log -Pattern 'failed due to signal|out of memory|bad_alloc|0xC0000005|0xC0000409|insufficient memory' -Quiet
  if (-not $caiu -or $vez -eq 3) { break }
  Write-Host ''
  Write-Host "O compilador caiu (quase sempre falta de memoria). Tentando de novo de onde parou ($($vez + 1) de 3)..." -ForegroundColor Yellow
  Start-Sleep -Seconds 10
}
Pop-Location
Remove-Item Env:\NODE_OPTIONS
if (-not $ok) {
  Write-Host ''
  Write-Host '----- primeiros erros do registro (mande estas linhas) -----' -ForegroundColor Yellow
  Select-String -Path $log -Pattern 'error:|FAILED|What went wrong|^e: |OutOfMemory|Java heap|failed due to signal|No space|too long|denied|0xC0000409|toolchain' | Select-Object -First 25 | ForEach-Object { $_.Line }
  Parar "O Gradle falhou. Registro completo em $log"
}

if ($Tipo -eq 'play') { $origem = 'android\app\build\outputs\bundle\release\app-release.aab'; $destino = "saida\localiza-facil-$versao-$VersionCode.aab" }
else { $origem = 'android\app\build\outputs\apk\release\app-release.apk'; $destino = "saida\localiza-facil-$versao-teste.apk" }
if (-not (Test-Path $origem)) { Parar "Nao achei $origem." }
Copy-Item $origem $destino -Force
$arquivo = (Resolve-Path $destino).Path
Write-Host ''
Write-Host "PRONTO: $arquivo ($([math]::Round((Get-Item $arquivo).Length / 1MB)) MB)" -ForegroundColor Green

# ================================================================ 6. proximo passo
if ($Tipo -eq 'apk') { InstalarSeTiverCabo $arquivo; exit 0 }
MostrarImpressao
Write-Host ''
Write-Host 'Envie no Play Console: Localiza Facil > Testar e lancar > Producao > Criar nova versao > enviar o .aab acima.'
Write-Host "Depois que a Play liberar, em localizafacilapp.com.br/admin/app.php salve a versao $versao (sai a notificacao de versao nova)."
Start-Process explorer.exe (Split-Path -Parent $arquivo)
