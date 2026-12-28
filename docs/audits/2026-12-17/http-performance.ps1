param([string]$BaseUrl = 'http://127.0.0.1:8012')
$ErrorActionPreference = 'Stop'
Add-Type -TypeDefinition @'
using System;
using System.Net.Http;
using System.Diagnostics;
using System.Threading.Tasks;
public class AuditTiming {
    public HttpResponseMessage Response;
    public double Milliseconds;
    public string Error;
    public static async Task<AuditTiming> Get(HttpClient client, string url) {
        var clock=Stopwatch.StartNew(); var value=new AuditTiming();
        try { value.Response=await client.GetAsync(url); }
        catch(Exception ex) { value.Error=ex.GetType().Name; }
        value.Milliseconds=clock.Elapsed.TotalMilliseconds;
        return value;
    }
}
'@
if ($BaseUrl -ne 'http://127.0.0.1:8012') { throw 'This bounded audit is restricted to the approved isolated local audit server.' }
$repo = (Resolve-Path "$PSScriptRoot/../../..").Path
$line = Get-Content -LiteralPath "$repo/.env" | Where-Object { $_ -match '^F2F_SEED_PASSWORD=' } | Select-Object -First 1
if (!$line) { throw 'Local seed password unavailable' }
$password = if ($env:AUDIT_HTTP_PASSWORD) { $env:AUDIT_HTTP_PASSWORD } else { ($line -split '=', 2)[1].Trim().Trim('"').Trim("'") }
$clients = [System.Collections.Generic.List[System.Net.Http.HttpClient]]::new()
$routes = @('/ar/', '/ar/families', '/ar/search', '/ar/reports/statistics')
$results = [System.Collections.Generic.List[object]]::new()
$loginStarted = [datetime]::UtcNow
function Add-Session {
    $handler = [System.Net.Http.HttpClientHandler]::new()
    $handler.CookieContainer = [System.Net.CookieContainer]::new()
    $client = [System.Net.Http.HttpClient]::new($handler)
    $client.Timeout = [timespan]::FromSeconds(60)
    $page = $client.GetStringAsync("$BaseUrl/ar/login").GetAwaiter().GetResult()
    $token = [regex]::Match($page, 'name="_token"[^>]*value="([^"]+)"').Groups[1].Value
    if (!$token) { throw 'CSRF token not found' }
    $data = [System.Collections.Generic.Dictionary[string,string]]::new()
    $data.Add('_token',$token); $data.Add('login','admin'); $data.Add('password',$password)
    $content = [System.Net.Http.FormUrlEncodedContent]::new($data)
    $response = $client.PostAsync("$BaseUrl/ar/login",$content).GetAwaiter().GetResult()
    if ([int]$response.StatusCode -ne 200 -or $response.RequestMessage.RequestUri.AbsolutePath -eq '/ar/login') { throw ('Login failed; status='+[int]$response.StatusCode+'; final_path='+$response.RequestMessage.RequestUri.AbsolutePath+'; no load requests issued for this session') }
    $response.Dispose(); $content.Dispose()
    $clients.Add($client)
}
function Measure-Batch([int]$Concurrency,[string]$Phase,[string[]]$Paths) {
    for ($offset=0; $offset -lt $Paths.Count; $offset += $Concurrency) {
        $pending = @()
        for ($j=0; $j -lt $Concurrency -and ($offset+$j) -lt $Paths.Count; $j++) {
            $path = $Paths[$offset+$j]
            $timer = [System.Diagnostics.Stopwatch]::StartNew()
            $task = [AuditTiming]::Get($clients[$j],"$BaseUrl$path")
            $pending += @{ Task=$task; Timer=$timer; Path=$path }
        }
        foreach ($p in $pending) {
            $status=0; $err=$null; $bytes=0
            try {
                $timing = $p.Task.GetAwaiter().GetResult()
                if ($timing.Error) { throw $timing.Error }
                $r = $timing.Response
                $p.Timer.Stop()
                $status=[int]$r.StatusCode
                $bytes=$r.Content.Headers.ContentLength
                if ($r.RequestMessage.RequestUri.AbsolutePath -eq '/ar/login') { $err='redirected_to_login' }
                if ($status -ne 200) { $err="HTTP_$status" }
                $r.Dispose()
            } catch { $p.Timer.Stop(); $err=$_.Exception.GetType().Name }
            $results.Add([pscustomobject]@{ phase=$Phase; concurrency=$Concurrency; route=$p.Path; ms=[math]::Round($timing.Milliseconds,2); status=$status; error=$err; bytes=$bytes })
        }
        if (@($results | Where-Object status -ge 500).Count -ge 2) { throw 'Stopped after repeated server errors' }
    }
}
try {
    1..5 | ForEach-Object { Add-Session }
    Measure-Batch 1 'warmup' $routes
    foreach ($route in $routes) { Measure-Batch 1 'baseline' @($route,$route,$route) }
    $mix = @(1..5 | ForEach-Object { $routes })
    Measure-Batch 1 'load' $mix
    Measure-Batch 5 'load' $mix
    $remaining = 62 - ([datetime]::UtcNow-$loginStarted).TotalSeconds
    if ($remaining -gt 0) { Start-Sleep -Seconds ([math]::Ceiling($remaining)) }
    1..5 | ForEach-Object { Add-Session }
    Measure-Batch 10 'load' $mix
} finally {
    foreach ($client in $clients) { $client.Dispose() }
    $summary = @($results | Where-Object phase -ne 'warmup' | Group-Object phase,concurrency,route | ForEach-Object {
        $rows=@($_.Group); $times=@($rows.ms | Sort-Object); $n=$times.Count
        [pscustomobject]@{phase=$rows[0].phase;concurrency=$rows[0].concurrency;route=$rows[0].route;n=$n;min_ms=$times[0];median_ms=if($n%2){$times[[int][math]::Floor($n/2)]}else{[math]::Round(($times[$n/2-1]+$times[$n/2])/2,2)};p95_ms=$times[[math]::Ceiling($n*.95)-1];statuses=@($rows.status | Group-Object | ForEach-Object { @{status=$_.Name;count=$_.Count} });errors=@($rows | Where-Object error | Select-Object -ExpandProperty error)}
    })
    [pscustomobject]@{utc=[datetime]::UtcNow.ToString('o');base_url=$BaseUrl;limitations=@('Diagnostic smoke load, not a clean benchmark: the PHPUnit suite was running concurrently on the same machine and may contend for CPU, database and storage.','Windows PHP development server is single worker; concurrency measures queueing and does not represent production capacity.','Synthetic local dataset: 40 families.','HTTP document latency only; excludes browser JavaScript, assets, rendering and Livewire interactions.','Small sample: p95 is effectively the maximum per route.','Independent authenticated sessions; only login audits/sessions/cache may change.');samples=$results.ToArray();summary=$summary} | ConvertTo-Json -Depth 10 | Set-Content -LiteralPath "$PSScriptRoot/http-performance-results.json" -Encoding utf8
    $summary | Select-Object phase,concurrency,route,n,min_ms,median_ms,p95_ms | Format-Table -AutoSize
}
