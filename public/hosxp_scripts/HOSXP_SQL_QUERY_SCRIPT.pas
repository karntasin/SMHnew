// =====================================================================
// SMH Clinical Quality & Safety Alert for HOSxP V3
// โรงพยาบาลค่ายสุรสิงหนาท (Surasinghanat Military Hospital - SMH)
// Native Pascal Script Architecture (Strictly matched with rheu_check)
// File Encoding: Windows-874 (TIS-620)
// =====================================================================
var
  fvn, fhn, ffname, flname, fage_str : string;
  fdepcode, fnow_str : string;
  fbps_str, fbpd_str, fpttype, fclaim : string;
  fallergy_text, furl, fchrome, flgn, fonlineid : string;
  fbw_str, fheight_str, fbmi_str : string;
  fegfr_str, fcontra_drugs, fexceed_drugs : string;
  fxray_unreported_items, fcancel_icd10 : string;
  fallergy_cnt, ftop, fresult, fcontra_cnt, fexceed_cnt, fxray_unreported_cnt : integer;
  fbps, fbpd : integer;
  fcrisis, fhighbp, fneed_authen, fmiss_cc, fimplausible : boolean;
  fmiss_smoke, fmiss_drink, fegfr_low, fhas_alert, fblock_dep, f_is_finance, f_is_doctor_room : boolean;
  f : TForm;
  img : TImage;
  cv : TCanvas;
  bt, bt2 : TButton;
begin
  fvn := '';
  try
    fvn := GetGlobalValue('VN');
  except
  end;
  if fvn = '' then
    exit;

  // 0. ตรวจสอบแผนก/จุดบริการที่ล็อกอิน (บล็อกแผนกทะเบียน, พยาธิ, รังสี, ห้องยา)
  fonlineid := get_onlineid;
  fdepcode := vartostr(getsqldata('select ifnull(depcode,"") from onlineuser where onlineid="' + fonlineid + '" limit 1'));
  if pos(',' + fdepcode + ',', ',001,004,005,013,042,045,062,') > 0 then
    exit;

  fblock_dep := (getsqldata('select count(*) from onlineuser where onlineid="' + fonlineid + '" and (department like "%ทะเบียน%" or department like "%รังสี%" or department like "%พยาธิ%" or department like "%จ่ายยา%" or department like "%รับยา%")') > 0);
  if fblock_dep then
    exit;

  fnow_str := FormatDateTime('yyyy-mm-dd hh:nn:ss', Now);

  // ตรวจสอบว่ากำลังใช้งานระบบออกใบเสร็จรับเงิน / ใบแจ้งหนี้ (ศูนย์เก็บเงิน 016 หรือเพิ่งบันทึก rcpt_debt ใน 10 วินาที)
  f_is_finance := (fdepcode = '016') or
    (getsqldata('select count(*) from onlineuser where onlineid="' + fonlineid + '" and (department like "%เก็บเงิน%" or department like "%การเงิน%" or department like "%ใบเสร็จ%")') > 0) or
    (getsqldata('select count(*) from rcpt_debt where vn="' + fvn + '" and abs(timestampdiff(second, concat(debt_date, " ", debt_time), "' + fnow_str + '")) <= 10') > 0);

  if not f_is_finance then
  begin
    // ป้องกันการเด้งตอนเริ่มส่งตรวจจากทะเบียน (ต้องมีข้อมูลซักประวัติ, วินิจฉัย, หรือ ER อย่างน้อย 1 ส่วน)
    if getsqldata('select (select count(*) from opdscreen where vn="' + fvn + '" and (ifnull(bw,0)>0 or ifnull(bps,0)>0 or trim(ifnull(cc,""))<>"")) + (select count(*) from ovstdiag where vn="' + fvn + '") + (select count(*) from er_regist where vn="' + fvn + '")') = 0 then
      exit;

    // ไม่แสดงแจ้งเตือนขณะสั่ง X-Ray หรือ Lab ในห้องตรวจ (ใช้เวลาเครื่อง Client เทียบกับ order_date_time ภายใน 8 วินาที ป้องกันเวลา Server/Client ต่างกัน)
    if getsqldata('select count(*) from xray_head where vn="' + fvn + '" and abs(timestampdiff(second, order_date_time, "' + fnow_str + '")) <= 8') > 0 then
      exit;
    if getsqldata('select count(*) from lab_head where vn="' + fvn + '" and abs(timestampdiff(second, concat(order_date, " ", order_time), "' + fnow_str + '")) <= 8') > 0 then
      exit;
  end;

  // ตรวจสอบ HN และชื่อผู้ป่วย
  fhn := vartostr(getsqldata('select hn from ovst where vn="' + fvn + '" '));
  if fhn = '' then
    exit;

  ffname := vartostr(getsqldata('select concat(ifnull(pname,""),ifnull(fname,"")) from patient where hn="' + fhn + '" '));
  flname := vartostr(getsqldata('select ifnull(lname,"") from patient where hn="' + fhn + '" '));
  fage_str := vartostr(getsqldata('select ifnull(timestampdiff(year, birthday, curdate()),"") from patient where hn="' + fhn + '" '));

  // 1. ตรวจสอบความสมเหตุสมผลของ นน. สส. BMI ตามช่วงอายุ (Plausibility Validation)
  fbw_str := vartostr(getsqldata('select ifnull(bw,"-") from opdscreen where vn="' + fvn + '" limit 1'));
  fheight_str := vartostr(getsqldata('select ifnull(height,"-") from opdscreen where vn="' + fvn + '" limit 1'));
  fbmi_str := vartostr(getsqldata('select ifnull(bmi,"-") from opdscreen where vn="' + fvn + '" limit 1'));
  fimplausible := (getsqldata('select count(*) from opdscreen s join ovst o on s.vn=o.vn join patient p on o.hn=p.hn where s.vn="' + fvn + '" and s.bw > 0 and s.height > 0 and ( (timestampdiff(year, p.birthday, curdate()) between 6 and 14 and (s.bw < 12 or s.bw > 100 or s.height < 80 or s.height > 185)) or (timestampdiff(year, p.birthday, curdate()) >= 15 and (s.bw < 25 or s.bw > 250 or s.height < 100 or s.height > 220)) or (timestampdiff(year, p.birthday, curdate()) < 6 and (s.bw < 1.5 or s.bw > 35 or s.height < 35 or s.height > 130)) or (s.bw > 120 and s.height < 100) or (s.bmi > 0 and (s.bmi < 10 or s.bmi > 65)) )') > 0);

  // 2. ตรวจสอบการคัดกรองบุหรี่และสุรา (Behavioral Screening)
  fmiss_smoke := (getsqldata('select count(*) from opdscreen where vn="' + fvn + '" and (smoking_type_id is null or trim(smoking_type_id) in ("","0"))') > 0);
  fmiss_drink := (getsqldata('select count(*) from opdscreen where vn="' + fvn + '" and (drinking_type_id is null or trim(drinking_type_id) in ("","0"))') > 0);

  // 3. ตรวจสอบความดันโลหิตล่าสุด (Hypertensive Alert - ใช้ค่าล่าสุดจาก opdscreen หรือ opdscreen_bp)
  fbps := getsqldata('select round(ifnull(bps,0)) from opdscreen where vn="' + fvn + '" order by vstdate desc, vsttime desc limit 1');
  fbpd := getsqldata('select round(ifnull(bpd,0)) from opdscreen where vn="' + fvn + '" order by vstdate desc, vsttime desc limit 1');
  if (fbps = 0) and (fbpd = 0) then
  begin
    if getsqldata('select count(*) from opdscreen_bp where vn="' + fvn + '" and (bps > 0 or bpd > 0)') > 0 then
    begin
      fbps := getsqldata('select round(ifnull(bps,0)) from opdscreen_bp where vn="' + fvn + '" and (bps > 0 or bpd > 0) order by screen_date desc, screen_time desc, opdscreen_bp_id desc limit 1');
      fbpd := getsqldata('select round(ifnull(bpd,0)) from opdscreen_bp where vn="' + fvn + '" and (bps > 0 or bpd > 0) order by screen_date desc, screen_time desc, opdscreen_bp_id desc limit 1');
    end;
  end;

  if fbps > 0 then fbps_str := inttostr(fbps) else fbps_str := '-';
  if fbpd > 0 then fbpd_str := inttostr(fbpd) else fbpd_str := '-';

  fcrisis := (fbps >= 180) or (fbpd >= 110);
  fhighbp := (not fcrisis) and (((fbps >= 160) and (fbps < 180)) or ((fbpd >= 100) and (fbpd < 110)));

  // 4. ตรวจสอบการขอรหัส Claim / Authen Code (ตรวจเฉพาะที่ระบบออกใบเสร็จ/ใบแจ้งหนี้ จาก rcpt_debt.sss_approval_code สำหรับสิทธิจ่ายตรง pttype=12)
  fneed_authen := False;
  if f_is_finance then
  begin
    fpttype := vartostr(getsqldata('select pttype from rcpt_debt where vn="' + fvn + '" order by debt_id desc limit 1'));
    if fpttype = '' then
      fpttype := vartostr(getsqldata('select pttype from ovst where vn="' + fvn + '" limit 1'));
    fclaim := vartostr(getsqldata('select trim(ifnull(sss_approval_code,"")) from rcpt_debt where vn="' + fvn + '" order by debt_id desc limit 1'));
    if (fpttype <> '') and (fclaim = '') then
    begin
      if (fpttype = '12') or (getsqldata('select count(*) from pttype where pttype="' + fpttype + '" and (pttype="12" or hipdata_code="OFC" or name like "%จ่ายตรง%")') > 0) then
        fneed_authen := True;
    end;
    if not fneed_authen then
      exit;
  end;

  // 5. ตรวจสอบประวัติการแพ้ยา (ตัดรายการยาที่ซ้ำกันออก Deduplication)
  fallergy_cnt := getsqldata('select count(distinct agent) from opd_allergy where hn="' + fhn + '" and agent is not null and trim(agent) <> ""');
  fallergy_text := '';
  if fallergy_cnt > 0 then
  begin
    fallergy_text := vartostr(getsqldata('select group_concat(distinct agent separator ", ") from opd_allergy where hn="' + fhn + '" and agent is not null and trim(agent) <> "" limit 1'));
    if length(fallergy_text) > 55 then
      fallergy_text := copy(fallergy_text, 1, 55) + '..';
  end;

  // 6. ตรวจสอบค่าไต eGFR และรายการยาเสี่ยงไต
  fegfr_str := vartostr(getsqldata('select round(g.egfr,1) from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1'));
  fegfr_low := (getsqldata('select count(*) from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 and g.egfr < 30 order by v.vstdate desc limit 1') > 0);

  // 6.1 ตรวจสอบยาที่ห้ามใช้ตามระดับ eGFR (Contraindicated)
  fcontra_cnt := getsqldata('select count(*) from opitemrece o where o.vn="' + fvn + '" and o.item_type="H" and ( ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 30 and o.icode in ("1560053","1560067","1620031","1630026","1640016","1660053","1670023") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 45 and o.icode in ("1690084","1640033") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 20 and o.icode in ("1590011","1640014") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 25 and o.icode in ("1580014") ) )');
  fcontra_drugs := '';
  if fcontra_cnt > 0 then
  begin
    fcontra_drugs := vartostr(getsqldata('select group_concat(distinct d.name separator ", ") from opitemrece o join drugitems d on o.icode=d.icode where o.vn="' + fvn + '" and o.item_type="H" and ( ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 30 and o.icode in ("1560053","1560067","1620031","1630026","1640016","1660053","1670023") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 45 and o.icode in ("1690084","1640033") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 20 and o.icode in ("1590011","1640014") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 25 and o.icode in ("1580014") ) ) limit 1'));
    if length(fcontra_drugs) > 45 then
      fcontra_drugs := copy(fcontra_drugs, 1, 45) + '..';
  end;

  // 6.2 ตรวจสอบขนาดยาเกินเพดาน Max (Empagliflozin 10 mg สั่งเกิน 10 mg/วัน เมื่อ eGFR < 45)
  fexceed_cnt := getsqldata('select count(*) from opitemrece o left join drugusage u on o.drugusage=u.drugusage where o.vn="' + fvn + '" and o.item_type="H" and o.icode in ("1590011","1640014") and (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 45 and (ifnull(u.iperdose,1) * ifnull(u.iperday,1) > 1)');
  fexceed_drugs := '';
  if fexceed_cnt > 0 then
  begin
    fexceed_drugs := vartostr(getsqldata('select group_concat(distinct d.name separator ", ") from opitemrece o join drugitems d on o.icode=d.icode where o.vn="' + fvn + '" and o.item_type="H" and o.icode in ("1590011","1640014") limit 1'));
    if length(fexceed_drugs) > 45 then
      fexceed_drugs := copy(fexceed_drugs, 1, 45) + '..';
  end;

  // 7. ตรวจสอบอาการสำคัญ (CC)
  fmiss_cc := (getsqldata('select count(*) from opdscreen where vn="' + fvn + '" and (cc is null or trim(cc)="")') > 0);

  // 8. ตรวจสอบการสั่ง X-Ray และห้องรังสียืนยันล้างฟิลม์แล้ว แต่ยังไม่ได้ลงผล (ปกติ/ผิดปกติ)
  fxray_unreported_cnt := getsqldata('select count(*) from xray_report r where r.vn="' + fvn + '" and r.confirm="Y" and (r.normal is null or trim(r.normal)="" or r.normal not in ("Y","N")) and r.examined_date is not null');
  fxray_unreported_items := '';
  if fxray_unreported_cnt > 0 then
  begin
    fxray_unreported_items := vartostr(getsqldata('select group_concat(distinct i.xray_items_name separator ", ") from xray_report r join xray_items i on r.xray_items_code=i.xray_items_code where r.vn="' + fvn + '" and r.confirm="Y" and (r.normal is null or trim(r.normal)="" or r.normal not in ("Y","N")) and r.examined_date is not null limit 1'));
    if length(fxray_unreported_items) > 48 then
      fxray_unreported_items := copy(fxray_unreported_items, 1, 48) + '..';
  end;

  // 9. ตรวจสอบรหัสวินิจฉัย ICD-10 ที่ถูกยกเลิก (cancel_icd10) - แสดงเฉพาะหน้าระบบงานห้องตรวจแพทย์เท่านั้น
  fcancel_icd10 := '';
  f_is_doctor_room := (not f_is_finance) and
    (fdepcode <> '002') and (fdepcode <> '003') and
    (getsqldata('select count(*) from onlineuser where onlineid="' + fonlineid + '" and department like "%คัดกรอง%"') = 0) and
    (getsqldata('select (select count(*) from ovst where vn="' + fvn + '" and trim(ifnull(doctor,""))<>"") + (select count(*) from ovstdiag where vn="' + fvn + '" and trim(ifnull(doctor,""))<>"")') > 0);
  if f_is_doctor_room then
  begin
    fcancel_icd10 := vartostr(getsqldata(
      'select group_concat(distinct icd10 separator ", ") from ovstdiag where vn="' + fvn + '" and upper(replace(trim(icd10),".","")) in (' +
    '"A1840","A1841","A1842","A1843","A1844","A1845","A1846","A1847","A1848","A1849","A3080","A3081","A3088","A774","B590","B591","B598","B599","B656","B782","CODE","D0000",' +
    '"D0001","D0002","D0003","D0004","D0005","D0006","D0007","D0008","D0009","D631","J1580","J685","K0089","K0440","K0441","K0523","K0611","K0623","K0889","K1089","K1184",' +
    '"L276","L406","L9880","L9888","M2368","M4500","M4501","M4502","M4503","M4504","M4505","M4506","M4507","M4508","M4509","M9200","M9201","M9202","M9203","M9204","M9205",' +
    '"M9206","M9207","M9209","M9979","N931","O49","O779","R5100","R5101","R65","S0180","S0181","S0188","S0242","S0247","S0252","S0253","S0254","S0257","S0259","S0262","S0263",' +
    '"S0264","S0265","S0266","S0267","S0269","S1180","S1188","S1222","S1223","S1224","S1228","S2180","S2181","S2188","S2202","S2203","S2204","S2205","S2209","S2212","S2218",' +
    '"S2219","S3180","S3181","S3188","S3189","S3202","S3203","S3204","S3205","S3209","S326","S3260","S3261","S3262","S3268","S3269","S4180","S4188","S4189","S4202","S4207",' +
    '"S4209","S4212","S4213","S4217","S4219","S4222","S4223","S4224","S4225","S4228","S4229","S4232","S4237","S4239","S4242","S4243","S4244","S4245","S4246","S4247","S4248",' +
    '"S4249","S5180","S5202","S5203","S5207","S5208","S5209","S5212","S5217","S5218","S5219","S5222","S5223","S5227","S5229","S5232","S5233","S5234","S5239","S5252","S5253",' +
    '"S5254","S5257","S5258","S5259","S5278","S5279","S6180","S6188","S6212","S6213","S6214","S6215","S6216","S6217","S6219","S7180","S7188","S7189","S7202","S7203","S7204",' +
    '"S7205","S7206","S7207","S7208","S7209","S7218","S7219","S7232","S7237","S7239","S7242","S7243","S7244","S7245","S7246","S7247","S7248","S7249","S8180","S8212","S8213",' +
    '"S8214","S8215","S8216","S8217","S8218","S8219","S8222","S8227","S8228","S8229","S8232","S8233","S8237","S8238","S8239","S9180","S9188","S9232","S9239","U00","U000",' +
    '"U5888","V708","V7080","V7081","V7082","V7083","V7084","V7088","V7089","V718","V7180","V7181","V7182","V7183","V7184","V7188","V7189","V728","V7280","V7281","V7282",' +
    '"V7283","V7284","V7288","V7289","V738","V7380","V7381","V7382","V7383","V7384","V7388","V7389","V748","V7480","V7481","V7482","V7483","V7484","V7488","V7489","V758",' +
    '"V7580","V7581","V7582","V7583","V7584","V7588","V7589","V768","V7680","V7681","V7682","V7683","V7684","V7688","V7689","V778","V7780","V7781","V7782","V7783","V7784",' +
    '"V7788","V7789","V788","V7880","V7881","V7882","V7883","V7884","V7888","V7889","Y0605","Y0606","Y0607","Y0615","Y0616","Y0617","Y0625","Y0626","Y0627","Y063","Y064",' +
    '"Y065","Y066","Y067","Y0685","Y0686","Y0687","Y0695","Y0696","Y0697","Y0705","Y0706","Y0707","Y0715","Y0716","Y0717","Y0725","Y0726","Y0727","Y0735","Y0736","Y0737",' +
    '"Y074","Y075","Y076","Y077","Y0785","Y0786","Y0787","Y0795","Y0796","Y0797","Y448","Y559","Y627"' +
      ') limit 1'
    ));
    if length(fcancel_icd10) > 45 then
      fcancel_icd10 := copy(fcancel_icd10, 1, 45) + '..';
  end;

  // รวมเงื่อนไขการแจ้งเตือน
  if f_is_finance then
  begin
    // ในหน้าการเงิน/ใบเสร็จ ให้แสดงเฉพาะแจ้งเตือน Authen Code เท่านั้น (ปิดแจ้งเตือนคลินิกอื่นทั้งหมด)
    fcrisis := False;
    fhighbp := False;
    fimplausible := False;
    fmiss_smoke := False;
    fmiss_drink := False;
    fmiss_cc := False;
    fallergy_cnt := 0;
    fcontra_cnt := 0;
    fexceed_cnt := 0;
    fegfr_low := False;
    fxray_unreported_cnt := 0;
    fcancel_icd10 := '';
  end;

  fhas_alert := False;
  if fcrisis or fhighbp then fhas_alert := True;
  if fneed_authen then fhas_alert := True;
  if fallergy_cnt > 0 then fhas_alert := True;
  if fimplausible then fhas_alert := True;
  if fmiss_smoke or fmiss_drink then fhas_alert := True;
  if (fcontra_cnt > 0) or (fexceed_cnt > 0) or fegfr_low then fhas_alert := True;
  if fmiss_cc then fhas_alert := True;
  if fxray_unreported_cnt > 0 then fhas_alert := True;
  if fcancel_icd10 <> '' then fhas_alert := True;

  if not fhas_alert then
    exit;

  // ดึงชื่อ User ในระบบ HOSxP เพื่อเชื่อมต่อ SSO อัตโนมัติ
  fonlineid := get_onlineid;
  flgn := vartostr(getsqldata('select kskloginname from onlineuser where onlineid="' + fonlineid + '" limit 1'));

  // กำหนด Web URL และ Chrome Path
  fchrome := 'C:\Program Files\Google\Chrome\Application\chrome.exe';
  furl := 'http://192.168.1.214/sss/my-app/public/login?hosxp_user=' + flgn + '&vn=' + fvn;

  // สร้างหน้าต่างแจ้งเตือน (TForm) ตามแบบ rheu_check
  f := TForm.Create(nil);
  f.Caption := 'ระบบแจ้งเตือนความปลอดภัยคลินิก (SMH Alert)  HN ' + fhn;
  f.Position := poScreenCenter;
  f.BorderStyle := bsDialog;
  f.Width := 800;
  f.Height := 600;

  img := TImage.Create(f);
  img.Parent := f;
  img.Left := 0;
  img.Top := 0;
  img.Width := f.ClientWidth;
  img.Height := 900;
  img.Picture.Bitmap.Width := f.ClientWidth;
  img.Picture.Bitmap.Height := 900;

  cv := img.Picture.Bitmap.Canvas;
  cv.Brush.Color := clWhite;
  cv.Pen.Color := clWhite;
  cv.Rectangle(0, 0, f.ClientWidth, 900);
  cv.Font.Style := fsBold;
  cv.Font.Name := f.Font.Name;

  // หัวเรื่อง Header
  ftop := 16;
  cv.Font.Size := 15;
  cv.Font.Color := clNavy;
  cv.TextOut(24, ftop, 'ระบบแจ้งเตือนความปลอดภัยและคุณภาพบริการ (SMH Alert)');
  ftop := ftop + 32;

  // ข้อมูลคนไข้
  cv.Font.Size := 12;
  cv.Font.Color := clBlack;
  cv.TextOut(24, ftop, 'ชื่อ-สกุล:  ' + ffname + '  ' + flname + ' (อายุ ' + fage_str + ' ปี)');
  cv.TextOut(440, ftop, 'HN: ' + fhn);
  cv.TextOut(590, ftop, 'VN: ' + fvn);
  ftop := ftop + 24;

  cv.Pen.Color := clSilver;
  cv.MoveTo(24, ftop);
  cv.LineTo(f.ClientWidth - 24, ftop);
  ftop := ftop + 12;

  // 1. แจ้งเตือนความดันโลหิตสูง
  if fcrisis then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 3;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ภาวะความดันโลหิตสูงวิกฤต (Hypertensive Crisis) !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'BP ปัจจุบัน: ' + fbps_str + '/' + fbpd_str + ' mmHg  ->  พัก 15 นาที วัดซ้ำ และรายงานแพทย์ทันที');
    ftop := ftop + 70;
  end
  else if fhighbp then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ความดันโลหิตสูงระดับ 2 (High BP Alert)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 32, 'BP ปัจจุบัน: ' + fbps_str + '/' + fbpd_str + ' mmHg  ->  แนะนำจัดคิวเข้าห้องตรวจและวัดซ้ำ');
    ftop := ftop + 70;
  end;

  // 2. แจ้งเตือน eGFR และการปรับขนาดยาไต
  if fcontra_cnt > 0 then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ห้ามใช้ยาตามเกณฑ์ไตเสื่อม (Contraindicated Renal Drugs) !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'eGFR ล่าสุด: ' + fegfr_str + ' ml/min | พบยาที่ห้ามใช้: ' + fcontra_drugs);
    ftop := ftop + 70;
  end
  else if fexceed_cnt > 0 then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ขนาดยาเกินเพดาน Max ตามช่วง eGFR (Empagliflozin Max 10 mg/วัน)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 32, 'eGFR ล่าสุด: ' + fegfr_str + ' ml/min | สั่งเกิน 1 เม็ด/วัน (Max 10 mg): ' + fexceed_drugs);
    ftop := ftop + 70;
  end
  else if fegfr_low then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ผู้ป่วยไตวายเรื้อรังรุนแรง Stage 4-5 (eGFR < 30 ml/min/1.73m2)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 32, 'eGFR ล่าสุด: ' + fegfr_str + ' ml/min  ->  ระมัดระวังการสั่งใช้ยาทุกกลุ่มที่ขับออกทางไต');
    ftop := ftop + 70;
  end;

  // 3. แจ้งเตือนประวัติแพ้ยา (Deduplicated)
  if fallergy_cnt > 0 then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ประวัติการแพ้ยา (Drug Allergy Alert) - พบ ' + inttostr(fallergy_cnt) + ' รายการ');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'รายการยาที่แพ้:  ' + fallergy_text);
    ftop := ftop + 70;
  end;

  // 4. แจ้งเตือนข้อมูลน้ำหนัก ส่วนสูง BMI ผิดปกติหรืออาจลงข้อมูลผิด (Plausibility Error)
  if fimplausible then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'โปรดตรวจสอบข้อมูล นน./ส่วนสูง/BMI อาจบันทึกผิดพลาด !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'อายุ ' + fage_str + ' ปี | นน. ' + fbw_str + ' กก. | สส. ' + fheight_str + ' ซม. | BMI ' + fbmi_str + ' (อาจพิมพ์ผิดหรือสลับช่อง)');
    ftop := ftop + 70;
  end;

  // 5. แจ้งเตือน Authen Code
  if fneed_authen then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 56);
    cv.LineTo(24, ftop + 56);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 12;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ยังไม่มีเลข Authen / Approval Code (สิทธิจ่ายตรง pttype=12)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 28, 'ไม่พบเลข sss_approval_code ใน rcpt_debt กรุณาขอรหัสอนุมัติสิทธิจ่ายตรงให้เรียบร้อย');
    ftop := ftop + 66;
  end;

  // 6. แจ้งเตือนคัดกรองบุหรี่/สุรา/CC ไม่ครบ
  if fmiss_smoke or fmiss_drink or fmiss_cc then
  begin
    cv.Pen.Color := clGray;
    cv.Pen.Width := 1;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 56);
    cv.LineTo(24, ftop + 56);
    cv.LineTo(24, ftop);

    cv.Font.Size := 12;
    cv.Font.Color := clBlack;
    cv.TextOut(36, ftop + 6, 'ตรวจสอบความสมบูรณ์ของการบันทึกข้อมูลคัดกรอง:');
    cv.Font.Size := 10;
    cv.Font.Color := clGray;
    if fmiss_smoke and fmiss_drink then
      cv.TextOut(36, ftop + 28, '- ยังไม่คัดกรองการสูบบุหรี่และการดื่มสุรา')
    else if fmiss_smoke then
      cv.TextOut(36, ftop + 28, '- ยังไม่คัดกรองการสูบบุหรี่')
    else if fmiss_drink then
      cv.TextOut(36, ftop + 28, '- ยังไม่คัดกรองการดื่มสุรา')
    else if fmiss_cc then
      cv.TextOut(36, ftop + 28, '- ยังไม่ระบุอาการสำคัญ (CC)');
    ftop := ftop + 66;
  end;

  // 7. แจ้งเตือนผล X-Ray ล้างฟิลม์แล้ว แต่ยังไม่ได้ลงผล (ปกติ/ผิดปกติ)
  if fxray_unreported_cnt > 0 then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ผล X-Ray ล้างฟิลม์แล้ว แต่ยังไม่ได้ลงผล (ปกติ/ผิดปกติ) !! (' + inttostr(fxray_unreported_cnt) + ' รายการ)');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'รายการ: ' + fxray_unreported_items + '  -> กรุณาลงผลการอ่านฟิลม์');
    ftop := ftop + 70;
  end;

  // 8. แจ้งเตือนรหัสวินิจฉัยที่ถูกยกเลิก (เฉพาะหน้าระบบงานห้องตรวจแพทย์ - กรอบเตือนพิเศษ 2 ชั้น)
  if fcancel_icd10 <> '' then
  begin
    cv.Pen.Color := clYellow;
    cv.Pen.Width := 6;
    cv.MoveTo(22, ftop - 2);
    cv.LineTo(f.ClientWidth - 22, ftop - 2);
    cv.LineTo(f.ClientWidth - 22, ftop + 62);
    cv.LineTo(22, ftop + 62);
    cv.LineTo(22, ftop - 2);

    cv.Pen.Color := clRed;
    cv.Pen.Width := 3;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'พบรหัสวินิจฉัยที่ถูกยกเลิก (' + fcancel_icd10 + ') !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'รหัสนี้ไม่มีในระบบเรียกเก็บเงิน NHSO กรุณาตรวจสอบ พิจารณาใช้รหัสอื่น');
    ftop := ftop + 70;
  end;

  // กรอบสีน้ำเงินรอบทั้งหน้าต่าง
  cv.Pen.Color := clNavy;
  cv.Pen.Width := 3;
  cv.MoveTo(8, 8);
  cv.LineTo(f.ClientWidth - 8, 8);
  cv.LineTo(f.ClientWidth - 8, ftop + 6);
  cv.LineTo(8, ftop + 6);
  cv.LineTo(8, 8);
  cv.Pen.Width := 1;
  img.Height := ftop + 12;

  // ปุ่มกด รับทราบ / ปิดหน้าต่าง
  bt := TButton.Create(f);
  bt.Parent := f;
  bt.Caption := 'รับทราบ / ปิดหน้าต่าง (Enter)';
  bt.Width := 230;
  bt.Height := 44;
  bt.Font.Size := 12;
  bt.Font.Style := fsBold;
  bt.Default := True;
  bt.Cancel := True;
  bt.ModalResult := mrOk;
  bt.Left := 24;
  bt.Top := ftop + 16;

  // ปุ่มเปิดดูข้อมูลใน SMH
  bt2 := TButton.Create(f);
  bt2.Parent := f;
  bt2.Caption := 'เปิดดูข้อมูลใน SMH';
  bt2.Width := 250;
  bt2.Height := 44;
  bt2.Font.Size := 12;
  bt2.Font.Style := fsBold;
  bt2.ModalResult := mrYes;
  bt2.Left := bt.Left + bt.Width + 16;
  bt2.Top := bt.Top;

  f.Height := ftop + 115;

  fresult := f.ShowModal;
  while fresult = mrYes do
  begin
    WinExec('"'+fchrome+'" --new-window "'+furl+'"');
    fresult := f.ShowModal;
  end;
  f.Free;
end;