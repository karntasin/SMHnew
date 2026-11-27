// =====================================================================
// FSHH Clinical Quality & Safety Alert for HOSxP V3
// โรงพยาบาลค่ายสุรสิงหนาท (Fort Surasinghanat Hospital)
// พัฒนาตามสถาปัตยกรรม Native Pascal Script ของ HOSxP (ดัดแปลงจาก rheu_check)
// File Encoding: Windows-874 (TIS-620) ห้ามบันทึกเป็น UTF-8
// =====================================================================
var
  fvn, fhn, fdepartment, ffname, flname : string;
  fbps_str, fbpd_str, fpttype, fclaim : string;
  fbps, fbpd, fallergy_cnt : integer;
  fallergy_text, furl, fchrome : string;
  fhas_alert, fneed_authen : boolean;
  fmiss_cc, fmiss_height, fmiss_smoke, fmiss_drink : boolean;
  ftop, fresult : integer;
  f : TForm;
  img : TImage;
  cv : TCanvas;
  bt_ok, bt_web : TButton;
begin
  fvn := GetGlobalValue('VN');
  fdepartment := GetGlobalValue('CURRENT_DEPCODE');

  // ตรวจสอบ VN ถ้าไม่มีให้ลองหาจาก HN
  if fvn = '' then
  begin
    fhn := GetGlobalValue('HN');
    if fhn <> '' then
      fvn := vartostr(getsqldata('select vn from ovst where hn="'+fhn+'" and vstdate=current_date() order by vn desc limit 1'));
  end;

  if fvn = '' then
    exit;

  // ตรวจสอบ HN และชื่อผู้ป่วย
  fhn := vartostr(getsqldata('select hn from ovst where vn="'+fvn+'" '));
  if fhn = '' then
    exit;

  ffname := vartostr(getsqldata('select concat(ifnull(pname,""),ifnull(fname,"")) from patient where hn="'+fhn+'" '));
  flname := vartostr(getsqldata('select ifnull(lname,"") from patient where hn="'+fhn+'" '));

  // 1. ตรวจสอบความดันโลหิต (Hypertensive Alert)
  fbps_str := vartostr(getsqldata('select trim(bps) from opdscreen where vn="'+fvn+'" and bps is not null and bps <> "" limit 1'));
  fbpd_str := vartostr(getsqldata('select trim(bpd) from opdscreen where vn="'+fvn+'" and bpd is not null and bpd <> "" limit 1'));
  fbps := strtointdef(fbps_str, 0);
  fbpd := strtointdef(fbpd_str, 0);

  // 2. ตรวจสอบการขอรหัส Claim / Authen Code
  fpttype := vartostr(getsqldata('select pttype from ovst where vn="'+fvn+'" limit 1'));
  fclaim := vartostr(getsqldata('select trim(claim_code) from ovst where vn="'+fvn+'" limit 1'));
  fneed_authen := false;
  if (fclaim = '') or (fclaim = '0') then
  begin
    if getsqldata('select count(*) from pttype where pttype="'+fpttype+'" and (hipdata_code in ("UCS","WEL","OFC","SSS") or pttype_group_id in (1,2))') > 0 then
      fneed_authen := true;
  end;

  // 3. ตรวจสอบประวัติการแพ้ยา
  fallergy_cnt := getsqldata('select count(*) from opd_allergy where hn="'+fhn+'"');
  fallergy_text := '';
  if fallergy_cnt > 0 then
  begin
    fallergy_text := vartostr(getsqldata('select group_concat(concat(agent," (",ifnull(symptom,"แพ้ยา"),")") separator ", ") from opd_allergy where hn="'+fhn+'" limit 1'));
    if length(fallergy_text) > 55 then
      fallergy_text := copy(fallergy_text, 1, 55) + '..';
  end;

  // 4. ตรวจสอบข้อมูลซักประวัติคัดกรองที่จำเป็น
  fmiss_cc := (getsqldata('select count(*) from opdscreen where vn="'+fvn+'" and (cc is null or trim(cc) = "")') > 0);
  fmiss_height := (getsqldata('select count(*) from opdscreen where vn="'+fvn+'" and (height is null or trim(height) = "" or height = "0")') > 0);
  fmiss_smoke := (getsqldata('select count(*) from opdscreen where vn="'+fvn+'" and (smoking_type_id is null or trim(smoking_type_id) = "" or smoking_type_id = "0")') > 0);
  fmiss_drink := (getsqldata('select count(*) from opdscreen where vn="'+fvn+'" and (drinking_type_id is null or trim(drinking_type_id) = "" or drinking_type_id = "0")') > 0);

  // เงื่อนไขในการแสดงหน้าต่างแจ้งเตือน
  fhas_alert := false;
  if (fbps >= 160) or (fbpd >= 100) then fhas_alert := true;
  if fneed_authen then fhas_alert := true;
  if fallergy_cnt > 0 then fhas_alert := true;
  if fmiss_cc or fmiss_height then fhas_alert := true;

  if not fhas_alert then
    exit;

  // กำหนด Web URL และ Chrome Path
  fchrome := 'C:\Program Files\Google\Chrome\Application\chrome.exe';
  if not fileexists(fchrome) then
    fchrome := 'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe';
  furl := 'http://localhost/settings/vn-script';

  // สร้างหน้าต่างแจ้งเตือน (TForm)
  f := TForm.Create(nil);
  f.Caption := 'แจ้งเตือนความปลอดภัยคลินิก (FSHH Clinical Alert) - HN ' + fhn;
  f.Position := poScreenCenter;
  f.BorderStyle := bsDialog;
  f.Width := 820;
  f.Height := 580;

  img := TImage.Create(f);
  img.Parent := f;
  img.Left := 0;
  img.Top := 0;
  img.Width := f.ClientWidth;
  img.Height := 800;
  img.Picture.Bitmap.Width := f.ClientWidth;
  img.Picture.Bitmap.Height := 800;

  cv := img.Picture.Bitmap.Canvas;
  cv.Brush.Color := clWhite;
  cv.Pen.Color := clWhite;
  cv.Rectangle(0, 0, f.ClientWidth, 800);
  cv.Font.Style := fsBold;
  cv.Font.Name := f.Font.Name;

  // หัวเรื่อง Header
  ftop := 14;
  cv.Font.Size := 16;
  cv.Font.Color := clNavy;
  cv.TextOut(24, ftop, 'ระบบแจ้งเตือนความปลอดภัยและคุณภาพบริการ (FSHH Alert)');
  ftop := ftop + 34;

  // ข้อมูลผู้ป่วย
  cv.Font.Size := 13;
  cv.Font.Color := clBlack;
  cv.TextOut(24, ftop, 'ชื่อ-สกุล:  ' + ffname + '  ' + flname);
  cv.TextOut(440, ftop, 'HN:  ' + fhn);
  cv.TextOut(620, ftop, 'VN:  ' + fvn);
  ftop := ftop + 26;

  cv.Pen.Color := clSilver;
  cv.MoveTo(24, ftop);
  cv.LineTo(f.ClientWidth - 24, ftop);
  ftop := ftop + 12;

  // 1. แจ้งเตือนความดันโลหิต
  if (fbps >= 180) or (fbpd >= 110) then
  begin
    // Crisis (Red)
    cv.Brush.Color := $00E1E1FF; // Light Red
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.Rectangle(24, ftop, f.ClientWidth - 24, ftop + 68);
    cv.Pen.Width := 1;

    cv.Font.Size := 14;
    cv.Font.Color := clRed;
    cv.TextOut(40, ftop + 10, 'ภาวะความดันโลหิตสูงวิกฤต (Hypertensive Crisis) !!');
    cv.Font.Size := 12;
    cv.Font.Color := clMaroon;
    cv.TextOut(40, ftop + 38, 'BP ปัจจุบัน: ' + fbps_str + '/' + fbpd_str + ' mmHg  ->  พัก 15 นาที วัดซ้ำ และรายงานแพทย์ทันที');
    ftop := ftop + 78;
  end
  else if (fbps >= 160) or (fbpd >= 100) then
  begin
    // High BP (Orange)
    cv.Brush.Color := $00E6F5FF; // Light Orange
    cv.Pen.Color := $000080FF; // Orange
    cv.Pen.Width := 2;
    cv.Rectangle(24, ftop, f.ClientWidth - 24, ftop + 68);
    cv.Pen.Width := 1;

    cv.Font.Size := 14;
    cv.Font.Color := $000080FF;
    cv.TextOut(40, ftop + 10, 'ความดันโลหิตสูงระดับ 2 (High BP Alert)');
    cv.Font.Size := 12;
    cv.Font.Color := clOlive;
    cv.TextOut(40, ftop + 38, 'BP ปัจจุบัน: ' + fbps_str + '/' + fbpd_str + ' mmHg  ->  แนะนำจัดคิวเข้าห้องตรวจและวัดความดันซ้ำ');
    ftop := ftop + 78;
  end;

  // 2. แจ้งเตือน Authen Code
  if fneed_authen then
  begin
    cv.Brush.Color := $00F0F8FF; // Light Azure
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.Rectangle(24, ftop, f.ClientWidth - 24, ftop + 60);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clBlue;
    cv.TextOut(40, ftop + 8, 'ยังไม่มีรหัสขอรับบริการ (Missing Claim / Authen Code)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(40, ftop + 32, 'สิทธิการรักษาต้องขอรหัส Authen จาก สปสช. กรุณาเสียบบัตรประชาชนเพื่อออกรหัสก่อนส่งตรวจ');
    ftop := ftop + 70;
  end;

  // 3. แจ้งเตือนประวัติแพ้ยา
  if fallergy_cnt > 0 then
  begin
    cv.Brush.Color := $00F5E6FF; // Light Purple
    cv.Pen.Color := clPurple;
    cv.Pen.Width := 2;
    cv.Rectangle(24, ftop, f.ClientWidth - 24, ftop + 60);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clPurple;
    cv.TextOut(40, ftop + 8, 'ประวัติการแพ้ยา (Drug Allergy Alert)');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(40, ftop + 32, 'รายการยาที่แพ้:  ' + fallergy_text);
    ftop := ftop + 70;
  end;

  // 4. แจ้งเตือนข้อมูลคัดกรองไม่ครบ
  if fmiss_cc or fmiss_height or fmiss_smoke or fmiss_drink then
  begin
    cv.Brush.Color := $00F7F7F7; // Light Gray
    cv.Pen.Color := clGray;
    cv.Pen.Width := 1;
    cv.Rectangle(24, ftop, f.ClientWidth - 24, ftop + 66);

    cv.Font.Size := 12;
    cv.Font.Color := clDkGray;
    cv.TextOut(40, ftop + 8, 'ตรวจสอบความสมบูรณ์ของการบันทึกข้อมูลคัดกรอง:');
    cv.Font.Size := 11;
    cv.Font.Color := clGray;
    if fmiss_cc then
      cv.TextOut(40, ftop + 34, '- ยังไม่ระบุอาการสำคัญ (CC)')
    else if fmiss_height then
      cv.TextOut(40, ftop + 34, '- ยังไม่ระบุส่วนสูง (ไม่สามารถคำนวณ BMI ได้)')
    else
      cv.TextOut(40, ftop + 34, '- ข้อมูลการสูบบุหรี่ / ดื่มสุรายังไม่ครบถ้วน');
    ftop := ftop + 76;
  end;

  // ขอบหน้าต่างโดยรวม
  cv.Pen.Color := clNavy;
  cv.Pen.Width := 3;
  cv.Brush.Style := bsClear;
  cv.Rectangle(6, 6, f.ClientWidth - 6, ftop + 8);
  cv.Pen.Width := 1;
  img.Height := ftop + 16;

  // ปุ่มกด
  bt_ok := TButton.Create(f);
  bt_ok.Parent := f;
  bt_ok.Caption := 'รับทราบ / ปิดหน้าต่าง (Enter)';
  bt_ok.Width := 220;
  bt_ok.Height := 44;
  bt_ok.Font.Size := 12;
  bt_ok.Font.Style := fsBold;
  bt_ok.Default := True;
  bt_ok.Cancel := True;
  bt_ok.ModalResult := mrOk;
  bt_ok.Left := 24;
  bt_ok.Top := ftop + 20;

  bt_web := TButton.Create(f);
  bt_web.Parent := f;
  bt_web.Caption := 'เปิดดูข้อมูลใน FSHH Web App';
  bt_web.Width := 250;
  bt_web.Height := 44;
  bt_web.Font.Size := 12;
  bt_web.Font.Style := fsBold;
  bt_web.ModalResult := mrYes;
  bt_web.Left := bt_ok.Left + bt_ok.Width + 16;
  bt_web.Top := bt_ok.Top;

  f.Height := ftop + 115;

  fresult := f.ShowModal;
  while fresult = mrYes do
  begin
    WinExec('"' + fchrome + '" --new-window "' + furl + '"');
    fresult := f.ShowModal;
  end;
  f.Free;
end;
