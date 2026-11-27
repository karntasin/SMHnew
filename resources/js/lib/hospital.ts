import { assetUrl } from '@/lib/asset';

export const HOSPITAL_NAME_TH = 'โรงพยาบาลค่ายสุรสิงหนาท';
export const HOSPITAL_NAME_EN = 'FORT SURASINGHANAT HOSPITAL';

/**
 * Resolve the primary official hospital logo URL for printable forms and reports.
 */
export function hospitalLogoUrl(): string {
  return assetUrl('images/official/hospital-logo.jpg');
}
