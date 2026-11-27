// =========================================================================
// FSHH Real-time Alert Test Script (สำหรับวางในหน้าต่าง Script แล้วกด [Execute])
// เชื่อมโยงฐานข้อมูลทดสอบ: 192.168.1.191 (DB: hos)
// =========================================================================

function ExtractJsonValue(const JsonText, Key: string): string;
var
  SearchKey, Sub: string;
  P1, P2: Integer;
begin
  Result := '';
  SearchKey := '"' + Key + '":"';
  P1 := Pos(SearchKey, JsonText);
  if P1 > 0 then
  begin
    P1 := P1 + Length(SearchKey);
    Sub := Copy(JsonText, P1, Length(JsonText) - P1 + 1);
    P2 := Pos('"', Sub);
    if P2 > 0 then
      Result := Copy(Sub, 1, P2 - 1);
  end;
end;

procedure CheckVnWithWebApp(VN: string);
var
  Http: Variant;
  JsonPayload, ResponseText, DeeplinkUrl, Title, Msg: string;
  ApiUrl: string;
  UserChoice: Integer;
begin
  ApiUrl := 'http://localhost/sss/my-app/public/api/hosxp/vn-check';

  try
    try
      Http := CreateOleObject('MSXML2.ServerXMLHTTP.6.0');
    except
      Http := CreateOleObject('MSXML2.ServerXMLHTTP');
    end;

    Http.Open('POST', ApiUrl, False);
    Http.SetRequestHeader('Content-Type', 'application/json; charset=utf-8');
    Http.SetRequestHeader('Accept', 'application/json');
    Http.SetTimeouts(500, 1000, 1000, 1500);

    JsonPayload := '{"vn":"' + VN + '"}';
    Http.Send(JsonPayload);

    if Http.Status = 200 then
    begin
      ResponseText := Http.ResponseText;

      if (Pos('"has_alert":true', ResponseText) > 0) or (Pos('"show_alert":true', ResponseText) > 0) then
      begin
        Title := ExtractJsonValue(ResponseText, 'title');
        Msg := ExtractJsonValue(ResponseText, 'message');
        DeeplinkUrl := ExtractJsonValue(ResponseText, 'deep_link_url');
        if Trim(DeeplinkUrl) = '' then
          DeeplinkUrl := ExtractJsonValue(ResponseText, 'deeplink_url');

        if Trim(Title) = '' then
          Title := 'ระบบแจ้งเตือนคุณภาพและสิทธิคนไข้ (FSHH Web App)';

        // แสดงกล่องแจ้งเตือนด้วย MessageDlg (รองรับ 100% ใน HOSxP FastScript)
        UserChoice := MessageDlg(
          Msg + #13#10#13#10 + '------------------------------------------' + #13#10 + 'กด [Yes] เพื่อเปิดดูรายละเอียดใน Web App' + #13#10 + 'กด [No] เพื่อปิดหน้าต่างนี้',
          mtWarning,
          [mbYes, mbNo],
          0
        );

        if UserChoice = mrYes then
        begin
          if Trim(DeeplinkUrl) <> '' then
            ShellExecute(0, 'open', PChar(DeeplinkUrl), nil, nil, 1);
        end;
      end
      else
      begin
        ShowMessage('VN: ' + VN + ' ตรวจสอบแล้ว ข้อมูลถูกต้องสมบูรณ์ ไม่พบข้อผิดพลาด');
      end;
    end
    else
    begin
      ShowMessage('เชื่อมต่อ Web App ไม่สำเร็จ (HTTP Code: ' + IntToStr(Http.Status) + ')');
    end;
  except
    on E: Exception do
      ShowMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ: ' + E.Message);
  end;
end;

// =========================================================================
// ส่วน Execution: จะทำงานทันทีเมื่อกดปุ่ม [Execute] (มุมซ้ายบน)
// =========================================================================
begin
  ShowMessage('FSHH vn_script: กำลังเริ่มทดสอบยิง VN 691123060012 ไปยัง Web App...');
  CheckVnWithWebApp('691123060012');
end.
