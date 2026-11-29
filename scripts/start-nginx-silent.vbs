' Start this install's Nginx with no console window.
Option Explicit
Dim WshShell, fso, scripts, web, nginx, prefix, phpExe, i
Set WshShell = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")
scripts = fso.GetParentFolderName(WScript.ScriptFullName)
web = fso.GetParentFolderName(scripts)
nginx = web & "\nginx_server\nginx.exe"
prefix = web & "\nginx_server"
If Not fso.FileExists(nginx) Then WScript.Quit 0

phpExe = FindDefaultPhpExe()
If phpExe <> "" Then
  WshShell.Run """" & phpExe & """ """ & scripts & "\refresh-nginx-conf.php""", 0, True
End If

If IsListening(80) Then WScript.Quit 0
WshShell.Run """" & nginx & """ -p """ & prefix & """ -c conf/nginx.conf", 0, False
For i = 1 To 10
  WScript.Sleep 400
  If IsListening(80) Then WScript.Quit 0
Next
WScript.Quit 0

Function FindDefaultPhpExe()
  Dim raw, key, slice, dir
  FindDefaultPhpExe = ""
  raw = ReadAllText(web & "\htdocs\panel\data\php-runtime.json")
  key = "8.0"
  If raw <> "" Then
    Dim picked
    picked = JsonString(raw, "default")
    If picked <> "" Then key = picked
  End If
  dir = ""
  If raw <> "" Then
    slice = VersionSlice(raw, key)
    If slice <> "" Then
      dir = Replace(JsonString(slice, "dir"), "\\", "\")
      dir = Replace(dir, "/", "\")
    End If
  End If
  If dir <> "" And fso.FileExists(dir & "\php.exe") Then
    FindDefaultPhpExe = dir & "\php.exe"
    Exit Function
  End If
  dir = FindPhpDirByKey(key)
  If dir <> "" And fso.FileExists(dir & "\php.exe") Then
    FindDefaultPhpExe = dir & "\php.exe"
  End If
End Function

Function VersionSlice(raw, key)
  Dim token, p
  VersionSlice = ""
  token = """" & key & """:"
  p = InStr(1, raw, token)
  If p < 1 Then Exit Function
  VersionSlice = Mid(raw, p, 900)
End Function

Function FindPhpDirByKey(key)
  Dim fold, subf, prefixName
  FindPhpDirByKey = ""
  prefixName = "php" & key
  On Error Resume Next
  Set fold = fso.GetFolder(web)
  If Err.Number <> 0 Then Exit Function
  On Error GoTo 0
  For Each subf In fold.SubFolders
    If LCase(Left(subf.Name, Len(prefixName))) = LCase(prefixName) Then
      If fso.FileExists(subf.Path & "\php.exe") Then
        FindPhpDirByKey = subf.Path
        Exit Function
      End If
    End If
  Next
End Function

Function JsonString(raw, key)
  Dim p, q1, q2
  JsonString = ""
  p = InStr(1, LCase(raw), """" & LCase(key) & """")
  If p < 1 Then Exit Function
  p = InStr(p, raw, ":")
  If p < 1 Then Exit Function
  q1 = InStr(p, raw, """")
  If q1 < 1 Then Exit Function
  q2 = InStr(q1 + 1, raw, """")
  If q2 <= q1 Then Exit Function
  JsonString = Mid(raw, q1 + 1, q2 - q1 - 1)
End Function

Function ReadAllText(path)
  Dim ts
  ReadAllText = ""
  If Not fso.FileExists(path) Then Exit Function
  Set ts = fso.OpenTextFile(path, 1)
  ReadAllText = ts.ReadAll
  ts.Close
End Function

Function IsListening(port)
  Dim rc
  rc = WshShell.Run("cmd /c netstat -ano | findstr /C:"":" & port & " "" | findstr LISTENING >nul", 0, True)
  IsListening = (rc = 0)
End Function
