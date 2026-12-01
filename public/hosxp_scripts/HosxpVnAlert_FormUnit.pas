unit HosxpVnAlert_FormUnit;

interface

procedure CheckVnWithWebApp(VN: string);
function ExtractJsonValue(const JsonText, Key: string): string;

implementation

{$R *.dfm}

// =========================================================================
// 1. JSON Helper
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

// =========================================================================
// 2. Main Check Procedure
// =========================================================================
procedure CheckVnWithWebApp(VN: string);
var
  Http: Variant;
  JsonPayload, ResponseText, DeeplinkUrl, Title, Msg, Severity: string;
  ApiUrl: string;
  UserChoice: Integer;
begin
  if Trim(VN) = '' then
  begin
    ShowMessage('FSHH vn_script: กรุณาระบุเลข VN ก่อนทำการตรวจสอบ');
    Exit;
  end;

  // URL ปลายทางของ Web App API (ทดสอบฐาน 192.168.1.191)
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
      end
      else
      begin
        ShowMessage('VN: ' + VN + ' ตรวจสอบแล้ว ข้อมูลถูกต้องสมบูรณ์ ไม่พบข้อผิดพลาด');
      end;
    end
    else
    begin
      ShowMessage('ไม่สามารถเชื่อมต่อ Web App ได้ (HTTP Status: ' + IntToStr(Http.Status) + ')');
    end;
  except
    on E: Exception do
      ShowMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ: ' + E.Message);
  end;
end;

// =========================================================================
// 3. Form Events
// =========================================================================
procedure THosxpVnAlert_Form.FormShow(Sender: TObject);
begin
  if Trim(EditVN.Text) <> '' then
    CheckVnWithWebApp(Trim(EditVN.Text));
end;

procedure THosxpVnAlert_Form.ButtonCheckClick(Sender: TObject);
begin
  CheckVnWithWebApp(Trim(EditVN.Text));
end;

procedure THosxpVnAlert_Form.ButtonCloseClick(Sender: TObject);
begin
  Close;
end;

// =========================================================================
// 4. Initialization: จะทำงานทันทีเมื่อกด [Run] ใน HOSxP!
// =========================================================================
var
  RunVN: string;
initialization
  RunVN := '';
  try
    RunVN := GetVariableAsString('Current_VN');
    if Trim(RunVN) = '' then
      RunVN := GetVariableAsString('VN');
  except
    RunVN := '';
  end;

  if Trim(RunVN) = '' then
    RunVN := '691123060012'; // VN ตัวอย่างจากฐาน 192.168.1.191

  // ยิงตรวจสอบทันทีเมื่อกด Run!
  CheckVnWithWebApp(RunVN);

end.
