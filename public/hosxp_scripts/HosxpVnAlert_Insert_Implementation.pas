// =========================================================================
// สำหรับแทรกในฟอร์มเดิมของ HOSxP (กรณีหน้าจอมีแท็บ Source และ DFM)
// วิธีวาง: ให้เลื่อนหาบรรทัด "implementation" แล้วนำโค้ดด้านล่างนี้ไปวางต่อท้าย
// =========================================================================

// --- เริ่มต้นส่วนที่ต้องคัดลอกไปวางใต้ implementation ---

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
  JsonPayload, ResponseText, DeeplinkUrl, Title, Msg, Severity: string;
  ApiUrl: string;
  UserChoice: Integer;
begin
  if Trim(VN) = '' then Exit;

  // URL ปลายทางของ Web App API (ทดสอบกับฐาน 192.168.1.191)
  ApiUrl := 'https://fshh-app.online/api/hosxp/vn-check';

  try
    try
      Http := CreateOleObject('MSXML2.ServerXMLHTTP.6.0');
    except
      Http := CreateOleObject('MSXML2.ServerXMLHTTP');
    end;

    Http.Open('POST', ApiUrl, False);
    Http.SetRequestHeader('Content-Type', 'application/json; charset=utf-8');
    Http.SetRequestHeader('Accept', 'application/json');

    // Timeout: Resolve=500ms, Connect=1000ms, Send=1000ms, Receive=1500ms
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
        Severity := ExtractJsonValue(ResponseText, 'severity');

        if Trim(Title) = '' then
          Title := 'ระบบแจ้งเตือนคุณภาพและสิทธิคนไข้ (FSHH Web App)';

        if Trim(DeeplinkUrl) <> '' then
        begin
          UserChoice := Application.MessageBox(
            PChar(Msg + #13#10#13#10 + '------------------------------------------' + #13#10 + 'กด [Yes] เพื่อเปิดดูรายละเอียดใน Web App' + #13#10 + 'กด [No] เพื่อปิดหน้าต่างนี้'),
            PChar(Title),
            MB_YESNO + MB_ICONWARNING
          );

          if UserChoice = IDYES then
            ShellExecute(0, 'open', PChar(DeeplinkUrl), nil, nil, 1);
        end
        else
        begin
          ShowMessage(Msg);
        end;
      end;
    end;
  except
    // ไม่บล็อกการทำงานหลักของ HOSxP
  end;
end;

// --- สิ้นสุดส่วนฟังก์ชัน ---

// ตัวอย่างการเรียกใช้งานใน Event บันทึก หรือปุ่มกด:
// CheckVnWithWebApp(GetVariableAsString('VN'));
// หรือ CheckVnWithWebApp(GetFieldValue('vn'));
