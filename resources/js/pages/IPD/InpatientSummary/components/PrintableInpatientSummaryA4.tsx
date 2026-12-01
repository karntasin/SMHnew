import React from 'react';

export interface OperationItem {
  procedure: string;
  icd9?: string;
  date?: string;
  time_in?: string;
  time_out?: string;
}

export interface InpatientSummaryFormData {
  hospital_name?: string;
  an: string;
  id_no: string;
  hn: string;
  vn?: string;

  patient_name: string;
  patient_address: string;
  hometell: string;

  person_name: string;
  person_relation: string;
  person_address: string;
  person_tel: string;

  sex: string;
  marry_status: string;
  occupation: string;
  ethnic_group: string;
  nationality: string;
  religion: string;

  dob: string;
  age_years: number | string;
  age_months: number | string;
  age_days: number | string;

  gravidity: number | string;
  parity: number | string;
  living_children: number | string;
  condition_of_child: string;
  birthweight: string;

  ward_code?: string;
  ward_name: string;
  department: string;
  admit_date: string;
  admit_time?: string;
  admit_datetime_full?: string;
  dc_date: string;
  dc_time?: string;
  length_of_stay: number | string;
  pttype: string;

  principal_diagnosis: string;
  principal_icd: string;
  comorbidity: string;
  comorbidity_icd: string;
  complication: string;
  complication_icd: string;
  other_diagnosis: string;
  other_icd: string;
  external_cause: string;
  external_cause_icd: string;
  coder_name: string;

  operations: OperationItem[];

  tracheostomy: boolean;
  respiratory_support: boolean;
  other_non_or: string;

  dc_status: string; // '1'..'9'
  dc_type: string;   // '1'..'5', '8', '9'
  refer_hospital: string;

  attending_physician: string;
  doctor_license: string;
  approved_by: string;
}

interface PrintableInpatientSummaryA4Props {
  data: InpatientSummaryFormData;
  hideToolbar?: boolean;
}

export default function PrintableInpatientSummaryA4({
  data,
}: PrintableInpatientSummaryA4Props) {
  const operations = data.operations || [];
  const displayOps: (OperationItem | null)[] = [
    operations[0] || null,
    operations[1] || null,
    operations[2] || null,
    operations[3] || null,
  ];

  const dcStatusList = [
    { code: '1', label: '1. COMPLETE RECOVERY' },
    { code: '2', label: '2. IMPROVED' },
    { code: '3', label: '3. NOT IMPROVED' },
    { code: '4', label: '4. NORMAL DELIVERY' },
    { code: '5', label: '5. UNDELIVERY' },
    { code: '6', label: '6. NORMAL CHILD DICHARGE WITH MOTHER' },
    { code: '7', label: '7. NORMAL CHILD DICHARGE SEPARETERY' },
    { code: '8', label: '8. STILLBIRTH' },
    { code: '9', label: '9. DEAD' },
  ];

  const dcTypeList = [
    { code: '1', label: '1. WITH IMPROVAL' },
    { code: '2', label: '2. AGAINST ADVICE' },
    { code: '3', label: '3. ESCAPE' },
    { code: '4', label: '4. BY TRANSFER' },
    { code: '5', label: '5. OTHER' },
    { code: '8', label: '8. DEAD,AUTOPSY' },
    { code: '9', label: '9. DEAD,NO AUTOPSY' },
  ];

  return (
    <div id="printArea" className="text-black print:m-0 print:p-0">
      <style>{`
        @import url('https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap');

        .a4-page-summary {
          width: 210mm;
          height: 297mm;
          min-height: 297mm;
          max-height: 297mm;
          margin: 0 auto;
          background: white;
          box-shadow: 0 10px 25px rgba(0, 0, 0, 0.35);
          padding: 7mm 9mm 6mm 9mm;
          box-sizing: border-box;
          display: flex;
          flex-direction: column;
          justify-content: space-between;
          position: relative;
          overflow: hidden;
          font-family: 'Sarabun', 'TH Sarabun New', sans-serif;
          color: #000;
        }

        @media print {
          @page {
            size: A4 portrait;
            margin: 0;
          }
          body {
            background: white !important;
            margin: 0 !important;
            padding: 0 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
          }
          .a4-page-summary {
            margin: 0 !important;
            box-shadow: none !important;
            width: 210mm !important;
            height: 297mm !important;
          }
          .no-print {
            display: none !important;
          }
        }
      `}</style>

      <div className="a4-page-summary select-none text-[8.5pt] leading-tight">
        <div className="flex-1 flex flex-col justify-start overflow-hidden">
          {/* ================= Header ================= */}
          <div className="flex items-center justify-between pb-1 mb-1 border-b-2 border-black shrink-0">
            <div className="w-1/3 text-center">
              <div className="font-bold text-[9.5pt] uppercase tracking-wide leading-tight">Ministry of Public Health</div>
              <div className="font-bold text-[9.5pt] uppercase tracking-widest leading-tight">Thailand</div>
            </div>
            <div className="w-1/3 flex justify-center">
              <img
                src="/images/official/garuda.png"
                alt="Garuda"
                className="w-10 h-10 object-contain"
                onError={(e) => {
                  (e.target as HTMLElement).style.display = 'none';
                }}
              />
            </div>
            <div className="w-1/3 text-right">
              <div className="font-bold text-[10.5pt] leading-tight">แบบ รง. 501</div>
              <div className="text-[8.5pt] font-semibold leading-tight truncate">{data.hospital_name || 'โรงพยาบาลค่ายสุรสิงหนาท'}</div>
              <div className="font-bold text-[9.5pt] tracking-wider uppercase leading-tight">In-Patient Summary</div>
            </div>
          </div>

          {/* ================= Box 1, 2, 3 ================= */}
          <div className="border border-black grid grid-cols-12 shrink-0">
            <div className="col-span-4 border-r border-black px-1.5 py-0.5">
              <div className="text-[7pt] uppercase font-bold text-gray-700 leading-tight">1 ADMISSION NUMBER</div>
              <div className="text-[12.5pt] font-bold text-center tracking-wider leading-tight py-0.5 truncate" data-ipd-field="an">
                {data.an || '-'}
              </div>
            </div>
            <div className="col-span-4 border-r border-black px-1.5 py-0.5">
              <div className="flex justify-between items-center text-[7pt] text-gray-700 leading-tight">
                <span className="uppercase font-bold">2 ID. NO</span>
                <span className="text-[6.5pt]">เลขบัตรประชาชน</span>
              </div>
              <div className="text-[11.5pt] font-bold text-center tracking-wider leading-tight py-0.5 truncate" data-ipd-field="id_no">
                {data.id_no || '-'}
              </div>
            </div>
            <div className="col-span-4 px-1.5 py-0.5">
              <div className="text-[7pt] uppercase font-bold text-gray-700 leading-tight">3 HOSPITAL NUMBER</div>
              <div className="text-[12.5pt] font-bold text-center tracking-wider leading-tight py-0.5 truncate" data-ipd-field="hn">
                {data.hn || '-'}
              </div>
            </div>
          </div>

          {/* ================= Box 4, 5 ================= */}
          <div className="border-x border-b border-black grid grid-cols-12 min-h-[34px] max-h-[42px] overflow-hidden shrink-0">
            <div className="col-span-5 border-r border-black px-1.5 py-0.5 overflow-hidden">
              <div className="text-[7pt] uppercase font-bold text-gray-700 leading-tight">4 PATIENT NAME</div>
              <div className="text-[10pt] font-bold pt-0.5 truncate leading-tight" data-ipd-field="patient_name">
                {data.patient_name || '-'}
              </div>
            </div>
            <div className="col-span-7 px-1.5 py-0.5 overflow-hidden">
              <div className="text-[7pt] uppercase font-bold text-gray-700 flex justify-between leading-tight">
                <span>5 PATIENT ADDRESS</span>
                <span className="truncate ml-2">HOMETELL: <strong className="font-bold">{data.hometell || '-'}</strong></span>
              </div>
              <div className="text-[7.5pt] font-medium pt-0.5 leading-tight break-words line-clamp-2" data-ipd-field="patient_address">
                {data.patient_address || '-'}
              </div>
            </div>
          </div>

          {/* ================= Box 8, 9, 10, 7, สัญชาติ, RELIGION ================= */}
          <div className="border-x border-b border-black grid grid-cols-12 text-center text-[7.5pt] shrink-0">
            <div className="col-span-2 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">8 SEX</div>
              <div className="font-semibold py-0.5 truncate leading-tight" data-ipd-field="sex">{data.sex || '-'}</div>
            </div>
            <div className="col-span-2 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">9 MARRY STATUS</div>
              <div className="font-semibold py-0.5 truncate leading-tight" data-ipd-field="marry_status">{data.marry_status || '-'}</div>
            </div>
            <div className="col-span-2 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">10 OCCUPATION</div>
              <div className="font-semibold py-0.5 truncate leading-tight" data-ipd-field="occupation">{data.occupation || '-'}</div>
            </div>
            <div className="col-span-2 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">7 ETHNIC GROUP</div>
              <div className="font-semibold py-0.5 truncate leading-tight" data-ipd-field="ethnic_group">{data.ethnic_group || 'ไทย'}</div>
            </div>
            <div className="col-span-2 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">สัญชาติ</div>
              <div className="font-semibold py-0.5 truncate leading-tight" data-ipd-field="nationality">{data.nationality || 'ไทย'}</div>
            </div>
            <div className="col-span-2 p-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">RELIGION</div>
              <div className="font-semibold py-0.5 truncate leading-tight" data-ipd-field="religion">{data.religion || 'พุทธ'}</div>
            </div>
          </div>

          {/* ================= Box 11, 12, 13, 14, 15, 16, 17 ================= */}
          <div className="border-x border-b border-black grid grid-cols-12 text-center text-[7.5pt] shrink-0">
            <div className="col-span-3 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">11 DATE OF BIRTH</div>
              <div className="font-semibold py-0.5 truncate leading-tight" data-ipd-field="dob">{data.dob || '-'}</div>
            </div>
            <div className="col-span-3 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6pt] uppercase font-bold text-gray-700 leading-tight">12 AGE AT ADMISSION</div>
              <div className="grid grid-cols-3 text-[7.5pt] font-semibold pt-0.5 border-t border-gray-200 mt-0.5 leading-tight">
                <span>{data.age_years || 0} <span className="text-[6pt] text-gray-500 font-normal">Y</span></span>
                <span>{data.age_months || 0} <span className="text-[6pt] text-gray-500 font-normal">M</span></span>
                <span>{data.age_days || 0} <span className="text-[6pt] text-gray-500 font-normal">D</span></span>
              </div>
            </div>
            <div className="col-span-1 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6pt] uppercase font-bold text-gray-700 truncate leading-tight" title="13 GRAVIDITY">13 GRAV.</div>
              <div className="font-semibold py-0.5 leading-tight">{data.gravidity ?? 0}</div>
            </div>
            <div className="col-span-1 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6pt] uppercase font-bold text-gray-700 truncate leading-tight" title="14 PARITY">14 PAR.</div>
              <div className="font-semibold py-0.5 leading-tight">{data.parity ?? 0}</div>
            </div>
            <div className="col-span-1 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6pt] uppercase font-bold text-gray-700 truncate leading-tight" title="15 LIVING CHILDREN">15 LIVE</div>
              <div className="font-semibold py-0.5 leading-tight">{data.living_children ?? 0}</div>
            </div>
            <div className="col-span-2 border-r border-black p-0.5 overflow-hidden">
              <div className="text-[6pt] uppercase font-bold text-gray-700 truncate leading-tight">16 COND. OF CHILD</div>
              <div className="font-semibold py-0.5 truncate leading-tight">{data.condition_of_child || '-'}</div>
            </div>
            <div className="col-span-1 p-0.5 overflow-hidden">
              <div className="text-[6pt] uppercase font-bold text-gray-700 truncate leading-tight">17 WT.(g)</div>
              <div className="font-semibold py-0.5 truncate leading-tight">{data.birthweight || '-'}</div>
            </div>
          </div>

          {/* ================= Box 6: Person to be notified & Pttype ================= */}
          <div className="border-x border-b border-black grid grid-cols-12 min-h-[34px] max-h-[44px] overflow-hidden text-[7.5pt] shrink-0">
            <div className="col-span-3 border-r border-black px-1.5 py-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">6 PERSON TO BE NOTIFIED</div>
              <div className="text-[8pt] font-semibold truncate pt-0.5 leading-tight">
                NAME: <span className="font-bold">{data.person_name || '-'}</span>
              </div>
              <div className="text-[7pt] text-gray-600 truncate leading-tight">
                ความสัมพันธ์: <span className="font-medium">{data.person_relation || '-'}</span>
              </div>
            </div>
            <div className="col-span-6 border-r border-black px-1.5 py-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 flex justify-between leading-tight">
                <span>ADDRESS</span>
                <span className="truncate ml-2">TEL: <strong className="font-bold">{data.person_tel || '-'}</strong></span>
              </div>
              <div className="text-[7.5pt] pt-0.5 leading-tight break-words line-clamp-2">{data.person_address || '-'}</div>
            </div>
            <div className="col-span-3 px-1.5 py-0.5 bg-slate-50/50 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">สิทธิการรักษา</div>
              <div className="text-[7.5pt] font-bold pt-0.5 leading-tight break-words line-clamp-2 text-indigo-950" data-ipd-field="pttype">
                {data.pttype || '-'}
              </div>
            </div>
          </div>

          {/* ================= Box 18, 19, 20, 21 ================= */}
          <div className="border-x border-b border-black grid grid-cols-12 text-[7.5pt] shrink-0">
            <div className="col-span-3 border-r border-black px-1.5 py-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">18 WARD</div>
              <div className="font-bold text-[8.5pt] pt-0.5 truncate leading-tight" data-ipd-field="ward">
                {data.ward_code ? `${data.ward_code} ` : ''}{data.ward_name || '-'}
              </div>
            </div>
            <div className="col-span-3 border-r border-black px-1.5 py-0.5 overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">19 DEPARTMENT</div>
              <div className="font-bold text-[8.5pt] pt-0.5 truncate leading-tight" data-ipd-field="department">
                {data.department || '-'}
              </div>
            </div>
            <div className="col-span-4 border-r border-black px-1.5 py-0.5 text-[7pt] overflow-hidden">
              <div className="text-[6.5pt] uppercase font-bold text-gray-700 leading-tight">20 DATE OF : DAY-MONTH-YEAR TIME</div>
              <div className="flex justify-between pt-0.5 leading-tight">
                <span>ADMISSION:</span>
                <strong className="font-bold font-mono">{data.admit_datetime_full || `${data.admit_date} ${data.admit_time || ''}`.trim() || '-'}</strong>
              </div>
              <div className="flex justify-between leading-tight">
                <span>DISCHARGE:</span>
                <strong className="font-bold font-mono">{data.dc_date ? `${data.dc_date} ${data.dc_time || ''}`.trim() : '-'}</strong>
              </div>
            </div>
            <div className="col-span-2 px-1.5 py-0.5 text-center bg-slate-50/50 overflow-hidden">
              <div className="text-[6pt] uppercase font-bold text-gray-700 leading-tight">21 LENGTH OF STAY</div>
              <div className="text-[12pt] font-bold pt-0.5 leading-tight" data-ipd-field="length_of_stay">
                {data.length_of_stay !== undefined && data.length_of_stay !== '' ? data.length_of_stay : '-'}
              </div>
            </div>
          </div>

          {/* ================= Box 22: Diagnosis & Coding ================= */}
          <div className="border-x border-b border-black grid grid-cols-12 text-[7.5pt] shrink-0">
            {/* Left Column (60%): Clinical Diagnoses */}
            <div className="col-span-7 border-r border-black p-1 space-y-0.5 overflow-hidden">
              <div className="text-[7pt] uppercase font-bold text-gray-800 leading-tight">22 DIAGNOSIS</div>

              <div className="border-b border-dashed border-gray-300 pb-0.5" data-ipd-field="principal_diagnosis">
                <span className="text-[6.5pt] font-bold text-gray-600 block leading-tight">(1) PRINCIPAL DIAGNOSIS</span>
                <div className="min-h-[20px] max-h-[30px] overflow-hidden font-bold text-black pl-1 whitespace-pre-line break-words text-[8pt] leading-tight">
                  {data.principal_diagnosis || '-'}
                </div>
              </div>

              <div className="border-b border-dashed border-gray-300 pb-0.5" data-ipd-field="comorbidity">
                <span className="text-[6.5pt] font-bold text-gray-600 block leading-tight">(2) COMORBIDITY</span>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden text-black pl-1 whitespace-pre-line break-words text-[7.5pt] leading-tight">
                  {data.comorbidity || '-'}
                </div>
              </div>

              <div className="border-b border-dashed border-gray-300 pb-0.5" data-ipd-field="complication">
                <span className="text-[6.5pt] font-bold text-gray-600 block leading-tight">(3) COMPLICATION</span>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden text-black pl-1 whitespace-pre-line break-words text-[7.5pt] leading-tight">
                  {data.complication || '-'}
                </div>
              </div>

              <div className="border-b border-dashed border-gray-300 pb-0.5" data-ipd-field="other_diagnosis">
                <span className="text-[6.5pt] font-bold text-gray-600 block leading-tight">(4) OTHER DIAGNOSIS</span>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden text-black pl-1 whitespace-pre-line break-words text-[7.5pt] leading-tight">
                  {data.other_diagnosis || '-'}
                </div>
              </div>

              <div data-ipd-field="external_cause">
                <span className="text-[6.5pt] font-bold text-gray-600 block leading-tight">(5) EXTERNAL CAUSE OF INJURY</span>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden text-black pl-1 whitespace-pre-line break-words text-[7.5pt] leading-tight">
                  {data.external_cause || '-'}
                </div>
              </div>
            </div>

            {/* Right Column (40%): ICD Coding */}
            <div className="col-span-5 p-1 space-y-0.5 bg-slate-50/30 overflow-hidden flex flex-col justify-between">
              <div className="space-y-0.5">
                <div className="text-[7pt] uppercase font-bold text-gray-800 flex justify-between leading-tight">
                  <span>MAIN CONDITION (S)</span>
                  <span className="text-[6pt] text-gray-500 font-normal">มีได้รหัสเดียว</span>
                </div>
                <div className="min-h-[20px] max-h-[30px] overflow-hidden font-mono font-bold text-black border-b border-dashed border-gray-300 pb-0.5 pl-1 text-[8.5pt] leading-tight break-words" data-ipd-field="principal_icd">
                  {data.principal_icd || '-'}
                </div>

                <div className="text-[6.5pt] font-bold text-gray-600 leading-tight">COMORBIDITY (S)</div>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden font-mono text-black border-b border-dashed border-gray-300 pb-0.5 pl-1 text-[7.5pt] leading-tight break-words" data-ipd-field="comorbidity_icd">
                  {data.comorbidity_icd || '-'}
                </div>

                <div className="text-[6.5pt] font-bold text-gray-600 leading-tight">COMPLICATION(S)</div>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden font-mono text-black border-b border-dashed border-gray-300 pb-0.5 pl-1 text-[7.5pt] leading-tight break-words" data-ipd-field="complication_icd">
                  {data.complication_icd || '-'}
                </div>

                <div className="text-[6.5pt] font-bold text-gray-600 leading-tight">OTHER(S)</div>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden font-mono text-black border-b border-dashed border-gray-300 pb-0.5 pl-1 text-[7.5pt] leading-tight break-words" data-ipd-field="other_icd">
                  {data.other_icd || '-'}
                </div>

                <div className="text-[6.5pt] font-bold text-gray-600 leading-tight">EXTERNAL CAUSE(S)</div>
                <div className="min-h-[15px] max-h-[26px] overflow-hidden font-mono text-black pl-1 text-[7.5pt] leading-tight break-words" data-ipd-field="external_cause_icd">
                  {data.external_cause_icd || '-'}
                </div>
              </div>

              <div className="pt-1 border-t border-gray-300 text-[6.5pt] flex items-center justify-between leading-tight truncate">
                <span className="shrink-0">DIAGNOSIS ICD CODING BY CODER:</span>
                <strong className="font-medium underline ml-1 truncate">{data.coder_name || '..........................'}</strong>
              </div>
            </div>
          </div>

          {/* ================= Box 23: Operation (Operating Room Procedure) ================= */}
          <div className="border-x border-b border-black text-[7.5pt] shrink-0">
            <div className="grid grid-cols-12 bg-slate-100/70 border-b border-black px-1 py-0.5 font-bold text-[6.5pt] uppercase text-gray-800 leading-tight">
              <div className="col-span-6 pl-0.5">23 OPERATING ROOM PROCEDURE</div>
              <div className="col-span-2 text-center">DATE</div>
              <div className="col-span-2 text-center">TIME IN</div>
              <div className="col-span-2 text-center">TIME OUT</div>
            </div>

            <div className="divide-y divide-gray-200">
              {displayOps.map((op, idx) => (
                <div key={idx} className="grid grid-cols-12 px-1 h-[17px] text-[7pt] items-center leading-tight">
                  <div className="col-span-6 truncate font-medium pr-1">
                    {op ? (
                      <span>{op.procedure}</span>
                    ) : (
                      <span className="text-gray-300">...........................................................................</span>
                    )}
                  </div>
                  <div className="col-span-2 text-center font-mono truncate">{op?.date || '-'}</div>
                  <div className="col-span-2 text-center font-mono truncate">{op?.time_in || '-'}</div>
                  <div className="col-span-2 text-center font-mono truncate">{op?.time_out || '-'}</div>
                </div>
              ))}
            </div>
          </div>

          {/* ================= Box 24: Non-Operating Room Procedure ================= */}
          <div className="border-x border-b border-black px-1.5 py-0.5 text-[7pt] shrink-0 overflow-hidden">
            <div className="font-bold text-[6.5pt] uppercase text-gray-800 mb-0.5 leading-tight">24 NON OPERATING ROOM PROCEDURE</div>
            <div className="flex flex-wrap items-center gap-x-3 gap-y-0.5 leading-tight">
              <span className="inline-flex items-center gap-1 shrink-0">
                <strong>1.</strong> ({data.tracheostomy ? '✓' : ' '}) TRACHEOSTOMY
              </span>
              <span className="inline-flex items-center gap-1 shrink-0">
                <strong>2.</strong> ({data.respiratory_support ? '✓' : ' '}) RESPIRATORY SUPPORT
              </span>
              <span className="inline-flex items-center gap-1 flex-1 min-w-0 truncate">
                <strong>3.</strong> ({data.other_non_or ? '✓' : ' '}) <span className="truncate">{data.other_non_or || '................................................................................................'}</span>
              </span>
            </div>
          </div>

          {/* ================= Box 25, 26: Discharge Status & Discharge Type ================= */}
          <div className="border-x border-b border-black grid grid-cols-12 text-[6.5pt] shrink-0">
            {/* Box 25: Discharge Status */}
            <div className="col-span-6 border-r border-black px-1.5 py-0.5 overflow-hidden">
              <div className="font-bold text-[6.5pt] uppercase text-gray-800 mb-0.5 leading-tight">25 DISCHARGE STATUS</div>
              <div className="grid grid-cols-2 gap-x-1 gap-y-0.5 leading-tight">
                {dcStatusList.map((item) => {
                  const isSelected = String(data.dc_status) === item.code;
                  return (
                    <div
                      key={item.code}
                      className={`truncate ${isSelected ? 'font-bold text-black underline decoration-1' : 'text-gray-700'}`}
                    >
                      {item.label}
                    </div>
                  );
                })}
              </div>
            </div>

            {/* Box 26: Discharge Type */}
            <div className="col-span-6 px-1.5 py-0.5 flex flex-col justify-between overflow-hidden">
              <div>
                <div className="font-bold text-[6.5pt] uppercase text-gray-800 mb-0.5 leading-tight">26 DISCHARGE TYPE</div>
                <div className="grid grid-cols-2 gap-x-1 gap-y-0.5 leading-tight">
                  {dcTypeList.map((item) => {
                    const isSelected = String(data.dc_type) === item.code;
                    return (
                      <div
                        key={item.code}
                        className={`truncate ${isSelected ? 'font-bold text-black underline decoration-1' : 'text-gray-700'}`}
                      >
                        {item.label}
                      </div>
                    );
                  })}
                </div>
              </div>

              {data.refer_hospital && (
                <div className="mt-0.5 pt-0.5 border-t border-gray-300 text-[6pt] truncate leading-tight">
                  ชื่อสถานพยาบาลที่ส่งต่อ: <strong className="font-bold">{data.refer_hospital}</strong>
                </div>
              )}
            </div>
          </div>

          {/* Perinatal Death Notice banner */}
          <div className="border-x border-b border-black py-0.5 px-2 text-center text-[6pt] font-bold uppercase tracking-wider bg-slate-100 shrink-0 leading-tight">
            IN CASE OF PERINATAL DEATH COMPLETE DEATH CERTIFICATE ON OTHER SIDE OF FORM
          </div>
        </div>

        {/* ================= Signatures & Form Code Footer ================= */}
        <div className="pt-1.5 text-[7.5pt] shrink-0">
          <div className="grid grid-cols-12 items-end">
            <div className="col-span-6 pl-1">
              <div className="flex items-baseline gap-1">
                <span className="font-bold text-[7.5pt] shrink-0">ATTENDING PHYSICIAN:</span>
                <span className="font-bold border-b border-black min-w-[165px] max-w-[200px] text-center inline-block truncate" data-ipd-field="attending_physician">
                  {data.attending_physician || '...................................................'}
                </span>
              </div>
              {data.doctor_license && (
                <div className="text-[7pt] text-gray-600 pl-[115px] leading-tight">
                  ({data.doctor_license.startsWith('ว.') ? data.doctor_license : `ว.${data.doctor_license}`})
                </div>
              )}
            </div>

            <div className="col-span-6 pr-1 text-right">
              <div className="flex items-baseline justify-end gap-1">
                <span className="font-bold text-[7.5pt] shrink-0">APPROVED BY:</span>
                <span className="font-bold border-b border-black min-w-[155px] max-w-[190px] text-center inline-block truncate" data-ipd-field="approved_by">
                  {data.approved_by || '...................................................'}
                </span>
              </div>
              <div className="text-[6.5pt] text-gray-500 font-mono mt-0.5 leading-tight">
                FSHH-IPD-501 • โรงพยาบาลค่ายสุรสิงหนาท
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
