import React, { useState } from 'react';
import { hospitalLogoUrl } from '@/lib/hospital';

export interface DischargeSummaryFormData {
  hospital_name: string;
  hn: string;
  an: string;
  vn?: string;
  patient_name: string;
  age: string;
  gender: string;
  affiliation: string; // สังกัด
  ward: string;
  pttype: string;

  admit_date: string;
  admit_time: string;
  dc_date: string;
  dc_time: string;
  dc_status: string;
  dc_type: string;

  cause_of_admission: string;
  final_diag: string;
  investigation: string;
  treatment: string;
  result: string;
  rehabilitation_empowerment: string;
  home_medication: string;

  doctor_name: string;
  doctor_license: string;
}

interface PrintableDischargeA4Props {
  data: DischargeSummaryFormData;
  hideToolbar?: boolean;
  visiblePage?: number;
  layoutMode?: '1' | '2';
}

export default function PrintableDischargeA4({
  data,
  hideToolbar = false,
  visiblePage,
  layoutMode,
}: PrintableDischargeA4Props) {
  // '1': 1 หน้ามาตรฐาน (ตามแบบฟอร์มต้นแบบ)
  // '2': 2 หน้า (สำหรับเคสที่ข้อมูลการรักษา / ยากลับบ้านยาวเป็นพิเศษ)
  const [internalLayoutMode, setInternalLayoutMode] = useState<'1' | '2'>(layoutMode ?? '1');
  const pageLayoutMode = layoutMode ?? internalLayoutMode;
  const setPageLayoutMode = setInternalLayoutMode;
  const rootRef = React.useRef<HTMLDivElement>(null);
  const totalPages = pageLayoutMode === '2' ? 2 : 1;

  React.useLayoutEffect(() => {
    const root = rootRef.current;
    if (!root) return;
    const sheets = root.querySelectorAll<HTMLElement>('.a4-page');
    sheets.forEach((el, idx) => {
      el.style.display = !visiblePage || idx + 1 === visiblePage ? '' : 'none';
    });
  }, [visiblePage, pageLayoutMode, data]);

  const renderLines = (text: string, minRows = 2, bold = false) => {
    const lines = (text || '')
      .split('\n')
      .map((l) => l.trimEnd());
    const hasContent = lines.some((l) => l.trim() !== '');
    const displayLines = hasContent ? lines : Array.from({ length: minRows }, (_, i) => (i === 0 ? '-' : '\u00A0'));

    while (displayLines.length < minRows) {
      displayLines.push('\u00A0');
    }

    return (
      <div className={`space-y-0.5 text-sarabun-body ${bold ? 'font-semibold' : 'font-normal'}`}>
        {displayLines.map((line, idx) => (
          <div
            key={idx}
            className={`dotted-line-text w-full pb-0.5 whitespace-pre-wrap break-words ${
              line === '-' ? 'text-gray-400' : 'text-black'
            }`}
          >
            {line || '\u00A0'}
          </div>
        ))}
      </div>
    );
  };

  const renderHeader = (currentPage: number, pageCount: number) => (
    <div className="border-2 border-black rounded p-2 mb-2 bg-white text-black shrink-0">
      <div className="flex justify-between items-center gap-3 border-b-2 border-double border-black pb-1.5 mb-1.5">
        <div className="flex items-center gap-2.5 min-w-0 flex-1">
          <img
            src={hospitalLogoUrl()}
            alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท"
            className="w-10 h-10 object-contain shrink-0"
          />
          <div className="min-w-0">
            <div className="flex items-center gap-2 flex-wrap">
              <span className="text-[10pt] font-bold text-gray-900 leading-tight">
                {data.hospital_name || 'โรงพยาบาลค่ายสุรสิงหนาท'}
              </span>
              <span className="text-[8pt] bg-slate-100 border border-slate-500 px-1.5 py-0.2 rounded font-bold whitespace-nowrap leading-tight">
                หน้า {currentPage} จาก {pageCount}
              </span>
            </div>
            <div className="text-sarabun-title leading-tight mt-0.5">
              DISCHARGE SUMMARY (แบบบันทึกสรุปการจำหน่ายผู้ป่วยใน)
            </div>
          </div>
        </div>

        <div className="text-sarabun-body whitespace-nowrap font-normal shrink-0 text-right text-[9pt] leading-snug space-y-0.5">
          <div>
            <span>ADMIT DATE:</span>{' '}
            <strong className="dotted-line-text min-w-[74px] text-center inline-block">{data.admit_date || '-'}</strong>
          </div>
          <div>
            <span>D/C DATE:</span>{' '}
            <strong className="dotted-line-text min-w-[74px] text-center inline-block">{data.dc_date || '-'}</strong>
          </div>
        </div>
      </div>

      <div className="flex items-stretch justify-between gap-3">
        <div className="flex-1 grid grid-cols-12 gap-y-1 text-sarabun-body items-center font-normal">
          <div className="col-span-12 flex items-center min-w-0">
            <span className="shrink-0 font-bold">HN:</span>
            <strong className="dotted-line-text ml-1 min-w-[82px] text-center font-bold text-black">{data.hn || '-'}</strong>
            <span className="shrink-0 font-bold ml-2">ชื่อ-สกุล:</span>
            <strong className="dotted-line-text ml-1 flex-1 min-w-[130px] font-semibold text-black">{data.patient_name || '-'}</strong>
          </div>
          <div className="col-span-12 flex items-center min-w-0">
            <span className="shrink-0 font-bold">อายุ:</span>
            <strong className="dotted-line-text mx-1 min-w-[30px] text-center">{data.age || '-'}</strong>
            <span className="shrink-0">ปี</span>
            <span className="shrink-0 font-bold ml-2">เพศ:</span>
            <strong className="dotted-line-text ml-1 min-w-[34px] text-center">{data.gender || '-'}</strong>
            <span className="shrink-0 font-bold ml-2">สังกัด:</span>
            <strong className="dotted-line-text ml-1 flex-1 min-w-[90px] font-medium">{data.affiliation || '-'}</strong>
          </div>
          <div className="col-span-12 flex items-center min-w-0">
            <span className="shrink-0 font-bold">AN:</span>
            <strong className="dotted-line-text ml-1 min-w-[78px] text-center font-bold text-black">{data.an || '-'}</strong>
            <span className="shrink-0 font-bold ml-2">หอผู้ป่วย:</span>
            <span className="dotted-line-text ml-1 min-w-[90px] text-center">{data.ward || '-'}</span>
            <span className="shrink-0 font-bold ml-2">สิทธิ:</span>
            <span className="dotted-line-text ml-1 flex-1 truncate">{data.pttype || '-'}</span>
          </div>
        </div>

        {/* กล่องสติ๊กเกอร์คนไข้มาตรฐาน (50 x 25 mm) */}
        <div className="w-[50mm] h-[25mm] border border-dashed border-gray-400 rounded flex flex-col items-center justify-center bg-gray-50/50 shrink-0 select-none text-center">
          <span className="text-[10px] text-gray-500 font-semibold tracking-wide">สติ๊กเกอร์ผู้ป่วย (5x2.5 ซม.)</span>
          <span className="text-[9.5px] text-gray-700 font-mono font-bold">HN: {data.hn || '-'}</span>
          {data.an && <span className="text-[8.5px] text-gray-500 font-mono">AN: {data.an}</span>}
        </div>
      </div>
    </div>
  );

  const renderDateStrip = () => (
    <div className="flex flex-wrap items-center justify-between gap-2 pb-1.5 mb-1.5 border-b border-black text-sarabun-body">
      <div className="flex items-center gap-4">
        <span>
          <strong className="tracking-wide">ADMIT DATE</strong>{' '}
          <strong className="dotted-line-text min-w-[80px] text-center inline-block">{data.admit_date || '-'}</strong>
          {data.admit_time && <span className="ml-1 text-[9pt]">({data.admit_time} น.)</span>}
        </span>
        <span>
          <strong className="tracking-wide">D/C DATE</strong>{' '}
          <strong className="dotted-line-text min-w-[80px] text-center inline-block">{data.dc_date || '-'}</strong>
          {data.dc_time && <span className="ml-1 text-[9pt]">({data.dc_time} น.)</span>}
        </span>
      </div>
      {(data.dc_status || data.dc_type) && (
        <div className="text-[9pt] text-gray-800">
          สถานะ: <strong className="underline">{[data.dc_status, data.dc_type].filter(Boolean).join(' / ')}</strong>
        </div>
      )}
    </div>
  );

  const renderDoctorSignature = () => (
    <div className="pt-2 border-t-2 border-black mt-auto shrink-0 mb-1">
      <div className="flex justify-between items-end text-sarabun-body">
        <div className="space-y-0.5">
          <div className="text-[8.5pt] font-semibold text-slate-800">
            สถานะแบบบันทึก: สมบูรณ์ (Completed)
          </div>
          <div className="text-[8pt] text-gray-500 font-normal">
            FSHH-IPD-DC-01 (Rev. 2026) • โรงพยาบาลค่ายสุรสิงหนาท
          </div>
        </div>
        <div className="space-y-1">
          <div className="flex items-center justify-end">
            <span className="mr-2">ลงชื่อ</span>
            <span className="inline-block w-44 border-b border-black">&nbsp;</span>
            <span className="mx-2 font-bold">แพทย์ผู้รักษา</span>
            <span className="font-bold mr-1">เลข ว. :</span>
            <span className="w-24 text-center border-b border-black font-bold">
              {data.doctor_license || '\u00A0'}
            </span>
          </div>
          <div className="flex items-center justify-start pl-8">
            <div className="w-44 text-center">
              <span>(</span>
              <span className="font-medium mx-1">{data.doctor_name || '...........................................'}</span>
              <span>)</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  );

  const renderFooter = (currentPage: number, pageCount: number) => (
    <div className="pt-1.5 border-t border-black/40 flex justify-between items-center text-[8pt] text-gray-600 font-normal shrink-0 mt-1">
      <span>เอกสารสรุปการจำหน่ายผู้ป่วยใน (IPD Discharge Summary) • โรงพยาบาลค่ายสุรสิงหนาท</span>
      <span>หน้า {currentPage} จาก {pageCount} • HN: {data.hn || '-'} {data.an ? `• AN: ${data.an}` : ''}</span>
    </div>
  );

  return (
    <div ref={rootRef} id="printArea" className="w-[210mm] max-w-full space-y-6 text-black print:space-y-0 print:m-0 print:p-0">
      {/* Layout Control Toolbar (Screen Preview Only) */}
      <div className={hideToolbar ? 'hidden' : 'no-print bg-slate-900/90 text-white p-3 rounded-lg flex items-center justify-between text-xs shadow-md border border-slate-700'}>
        <div className="flex items-center space-x-2">
          <span className="font-semibold text-slate-300">รูปแบบการจัดหน้าเอกสาร:</span>
          <div className="inline-flex rounded-md shadow-xs bg-slate-800 p-0.5 border border-slate-600">
            <button
              type="button"
              onClick={() => setPageLayoutMode('1')}
              className={`px-3 py-1 rounded text-xs font-semibold transition ${
                pageLayoutMode === '1'
                  ? 'bg-emerald-600 text-white shadow-xs'
                  : 'text-slate-300 hover:text-white'
              }`}
            >
              1 หน้ามาตรฐาน (แนะนำ - ตามแบบฟอร์ม)
            </button>
            <button
              type="button"
              onClick={() => setPageLayoutMode('2')}
              className={`px-3 py-1 rounded text-xs font-medium transition ${
                pageLayoutMode === '2'
                  ? 'bg-emerald-600 text-white shadow-xs'
                  : 'text-slate-300 hover:text-white'
              }`}
            >
              2 หน้า (เมื่อรายการรักษา/ยากลับบ้านยาว)
            </button>
          </div>
        </div>

        <div className="text-slate-400 text-[11px]">
          ปัจจุบันแสดงผล: <strong className="text-emerald-400">{totalPages} หน้า</strong>
        </div>
      </div>

      <style>{`
        @import url('https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap');

        .a4-page {
          width: 210mm;
          height: 297mm;
          min-height: 297mm;
          max-height: 297mm;
          margin: 0 auto 24px auto;
          background: white;
          box-shadow: 0 10px 25px rgba(0, 0, 0, 0.35);
          padding: 9mm 12mm 8mm 12mm;
          box-sizing: border-box;
          display: flex;
          flex-direction: column;
          justify-content: space-between;
          position: relative;
          overflow: hidden;
          font-family: 'Sarabun', 'TH Sarabun New', sans-serif;
          color: #000;
        }

        .text-sarabun-title {
          font-size: 11.5pt;
          font-weight: 700;
          color: #000;
          line-height: 1.25;
        }
        .text-sarabun-heading {
          font-size: 10.2pt;
          font-weight: 700;
          color: #000;
          line-height: 1.3;
          letter-spacing: 0.01em;
        }
        .text-sarabun-body {
          font-size: 9.5pt;
          font-weight: 400;
          color: #000;
          line-height: 1.38;
        }
        .dotted-line-text {
          border-bottom: 1px dotted #000000;
          padding-bottom: 1.5px;
          display: inline-block;
        }

        @page {
          size: A4 portrait;
          margin: 0;
        }

        @media print {
          *, *::before, *::after {
            box-sizing: border-box !important;
          }
          html, body {
            width: 210mm !important;
            height: auto !important;
            background: white !important;
            margin: 0 !important;
            padding: 0 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            overflow: visible !important;
          }
          .no-print, header, aside {
            display: none !important;
          }
          main {
            display: block !important;
            width: 210mm !important;
            padding: 0 !important;
            margin: 0 !important;
            background: white !important;
            overflow: visible !important;
          }
          #printArea {
            width: 210mm !important;
            margin: 0 !important;
            padding: 0 !important;
          }
          .a4-page {
            width: 210mm !important;
            height: 297mm !important;
            min-height: 297mm !important;
            max-height: 297mm !important;
            margin: 0 !important;
            padding: 9mm 12mm 8mm 12mm !important;
            box-sizing: border-box !important;
            box-shadow: none !important;
            page-break-after: always !important;
            break-after: page !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
            overflow: hidden !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
            background: white !important;
          }
          .a4-page:last-child {
            page-break-after: avoid !important;
            break-after: auto !important;
          }
        }
      `}</style>

      {/* ==================== หน้าที่ 1 ==================== */}
      <div className="a4-page">
        <div className="flex-1 flex flex-col justify-start space-y-2">
          {renderHeader(1, totalPages)}
          {renderDateStrip()}

          {/* CAUSE OF ADMISSION */}
          <div data-ipd-field="cause_of_admission">
            <div className="text-sarabun-heading mb-0.5">CAUSE OF ADMISSION</div>
            {renderLines(data.cause_of_admission, totalPages === 1 ? 2 : 3, true)}
          </div>

          {/* FINALDIAG */}
          <div data-ipd-field="final_diag">
            <div className="text-sarabun-heading mb-0.5">FINALDIAG</div>
            {renderLines(data.final_diag, totalPages === 1 ? 2 : 4, true)}
          </div>

          {/* INVESTIGATION */}
          <div data-ipd-field="investigation">
            <div className="text-sarabun-heading mb-0.5">INVESTIGATION</div>
            {renderLines(data.investigation, totalPages === 1 ? 2 : 4)}
          </div>

          {/* TREATMENT */}
          <div data-ipd-field="treatment">
            <div className="text-sarabun-heading mb-0.5">TREATMENT</div>
            {renderLines(data.treatment, totalPages === 1 ? 3 : 5)}
          </div>

          {totalPages === 1 && (
            <>
              {/* RESULT */}
              <div data-ipd-field="result">
                <div className="text-sarabun-heading mb-0.5">RESULT</div>
                {renderLines(data.result, 2, true)}
              </div>

              {/* REHABILITATION AND EMPOWERMENT */}
              <div data-ipd-field="rehabilitation_empowerment">
                <div className="text-sarabun-heading mb-0.5">REHABILITATION AND EMPOWERMENT</div>
                {renderLines(data.rehabilitation_empowerment, 2)}
              </div>

              {/* HOME MEDICATION */}
              <div className="flex-1" data-ipd-field="home_medication">
                <div className="text-sarabun-heading mb-0.5">HOME MEDICATION</div>
                {renderLines(data.home_medication, 3)}
              </div>
            </>
          )}
        </div>

        {totalPages === 1 ? (
          <>
            {renderDoctorSignature()}
            {renderFooter(1, totalPages)}
          </>
        ) : (
          renderFooter(1, totalPages)
        )}
      </div>

      {/* ==================== หน้าที่ 2 (เมื่อเลือกโหมด 2 หน้า) ==================== */}
      {totalPages === 2 && (
        <div className="a4-page">
          <div className="flex-1 flex flex-col justify-start space-y-3">
            {renderHeader(2, totalPages)}
            {renderDateStrip()}

            {/* RESULT */}
            <div data-ipd-field="result">
              <div className="text-sarabun-heading mb-1">RESULT</div>
              {renderLines(data.result, 3, true)}
            </div>

            {/* REHABILITATION AND EMPOWERMENT */}
            <div data-ipd-field="rehabilitation_empowerment">
              <div className="text-sarabun-heading mb-1">REHABILITATION AND EMPOWERMENT</div>
              {renderLines(data.rehabilitation_empowerment, 4)}
            </div>

            {/* HOME MEDICATION */}
            <div className="flex-1" data-ipd-field="home_medication">
              <div className="text-sarabun-heading mb-1">HOME MEDICATION</div>
              {renderLines(data.home_medication, 8)}
            </div>
          </div>

          {renderDoctorSignature()}
          {renderFooter(2, totalPages)}
        </div>
      )}
    </div>
  );
}
