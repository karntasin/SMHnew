import React, { useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import PrintableInpatientSummaryA4, { InpatientSummaryFormData } from './components/PrintableInpatientSummaryA4';
import { Printer, ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';

interface PrintViewProps {
  formData: InpatientSummaryFormData;
  summary: any;
}

export default function PrintView({ formData }: PrintViewProps) {
  useEffect(() => {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('auto_print') === '1') {
      window.print();
    }
  }, []);

  const handleBack = () => {
    if (window.opener || window.history.length <= 1) {
      window.close();
      setTimeout(() => {
        router.get('/ipd/inpatient-summaries');
      }, 150);
    } else {
      window.history.back();
    }
  };

  return (
    <>
      <Head title={`พิมพ์ Admit Summary - ${formData.patient_name || ''} (AN: ${formData.an || ''})`} />

      <div className="bg-slate-800 min-h-screen text-slate-100 font-sans print:bg-white print:min-h-0 print:p-0 print:m-0 print:block">
        <div className="sticky top-0 z-50 bg-slate-900 border-b border-slate-700 px-4 py-2.5 flex items-center justify-between no-print print:hidden shadow-md">
          <div className="flex items-center space-x-2 text-xs">
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={handleBack}
              className="text-slate-200 border-slate-700 hover:bg-slate-800 text-xs flex items-center gap-1 font-medium"
            >
              <ArrowLeft className="w-3.5 h-3.5" />
              <span>ย้อนกลับ</span>
            </Button>
            <span className="font-semibold text-slate-200">
              Admit Summary: {formData.patient_name} (HN: {formData.hn}, AN: {formData.an || '-'})
            </span>
          </div>

          <div className="flex items-center space-x-2">
            <Button
              type="button"
              size="sm"
              onClick={() => window.print()}
              className="bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold rounded shadow flex items-center space-x-1.5"
            >
              <Printer className="w-4 h-4" />
              <span>สั่งพิมพ์ / Export เป็น PDF</span>
            </Button>
          </div>
        </div>

        <div className="p-4 sm:p-8 flex justify-center print:p-0 print:m-0 print:block">
          <PrintableInpatientSummaryA4 data={formData} />
        </div>
      </div>
    </>
  );
}
