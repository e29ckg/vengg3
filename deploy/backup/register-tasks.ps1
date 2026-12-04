param([Parameter(Mandatory=$true)][string]$ConfigPath,[switch]$Apply)
$ErrorActionPreference='Stop'
$config=Get-Content -LiteralPath $ConfigPath -Raw | ConvertFrom-Json
$runtime=[IO.Path]::GetFullPath($config.runtime_root)
$script=Join-Path $runtime 'backup.py'
$user=[Security.Principal.WindowsIdentity]::GetCurrent().Name
if(!(Test-Path -LiteralPath $config.pythonw) -or !(Test-Path -LiteralPath $script)){throw 'Initialize the private runtime and configure Python first.'}
$plans=@()
foreach($definition in $config.schedules){
    if($definition.name -notmatch '^[A-Za-z0-9_-]+$' -or $definition.job -notmatch '^[A-Za-z0-9_-]+$' -or $definition.time -notmatch '^([01][0-9]|2[0-3]):([0-5][0-9])$'){
        throw 'Invalid task name, job, or daily time.'
    }
    if($definition.job -notin @($config.projects.PSObject.Properties.Name)){throw 'Scheduled job missing from project settings.'}
    $existing=Get-ScheduledTask -TaskName $definition.name -TaskPath '\' -ErrorAction SilentlyContinue
    if($existing -and ($existing.Description -notlike 'Managed encrypted server backup:*' -or $existing.Actions.Arguments -notmatch [regex]::Escape($script))){
        throw ('Unmanaged task name exists; choose another name: '+$definition.name)
    }
    $plans+= [pscustomobject]@{Name=$definition.name;Job=$definition.job;Time=$definition.time;Timezone='Asia/Bangkok';User=$user;Apply=[bool]$Apply}
}
$plans | ConvertTo-Json
if(!$Apply){return}
foreach($definition in $config.schedules){
    $clock=$definition.time.Split(':')
    $trigger=New-ScheduledTaskTrigger -Daily -At $definition.time
    $day=[DateTimeOffset]::UtcNow.ToOffset([TimeSpan]::FromHours(7)).Date
    $trigger.StartBoundary=$day.AddHours([int]$clock[0]).AddMinutes([int]$clock[1]).ToString("yyyy-MM-dd'T'HH:mm:ss",[Globalization.CultureInfo]::InvariantCulture)+'+07:00'
    $action=New-ScheduledTaskAction -Execute $config.pythonw -Argument ('"'+$script+'" --config "'+[IO.Path]::GetFullPath($ConfigPath)+'" --job '+$definition.job) -WorkingDirectory $runtime
    $principal=New-ScheduledTaskPrincipal -UserId $user -LogonType Interactive -RunLevel Limited
    $options=New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Hours 3) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 10)
    Register-ScheduledTask -TaskName $definition.name -TaskPath '\' -InputObject (New-ScheduledTask -Action $action -Trigger $trigger -Principal $principal -Settings $options -Description ('Managed encrypted server backup: '+$definition.job)) -Force | Out-Null
}
