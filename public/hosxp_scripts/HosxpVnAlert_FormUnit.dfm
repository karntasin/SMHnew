object HosxpVnAlert_Form: THosxpVnAlert_Form
  Left = 320
  Top = 240
  Caption = 'ระบบแจ้งเตือนคุณภาพและสิทธิคนไข้ (FSHH / SMH)'
  ClientHeight = 150
  ClientWidth = 430
  Color = clBtnFace
  Font.Charset = DEFAULT_CHARSET
  Font.Color = clWindowText
  Font.Height = -11
  Font.Name = 'Tahoma'
  Font.Style = []
  OldCreateOrder = False
  Position = poScreenCenter
  OnShow = FormShow
  PixelsPerInch = 96
  TextHeight = 13
  object LabelTitle: TLabel
    Left = 24
    Top = 16
    Width = 370
    Height = 16
    Caption = 'ทดสอบเชื่อมต่อ Web App (ฐานทดสอบ 192.168.1.191)'
    Font.Charset = DEFAULT_CHARSET
    Font.Color = clNavy
    Font.Height = -13
    Font.Name = 'Tahoma'
    Font.Style = [fsBold]
    ParentFont = False
  end
  object LabelVN: TLabel
    Left = 24
    Top = 52
    Width = 90
    Height = 13
    Caption = 'เลขที่รับบริการ (VN):'
  end
  object EditVN: TEdit
    Left = 124
    Top = 48
    Width = 160
    Height = 21
    TabOrder = 0
    Text = '691123060012'
  end
  object ButtonCheck: TButton
    Left = 296
    Top = 46
    Width = 105
    Height = 25
    Caption = 'ตรวจสอบ VN'
    Default = True
    TabOrder = 1
    OnClick = ButtonCheckClick
  end
  object ButtonClose: TButton
    Left = 296
    Top = 95
    Width = 105
    Height = 25
    Cancel = True
    Caption = 'ปิดหน้าต่าง'
    TabOrder = 2
    OnClick = ButtonCloseClick
  end
end
