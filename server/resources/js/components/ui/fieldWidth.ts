export type FieldWidth = 'code' | 'short' | 'medium' | 'long';

export const FIELD_WIDTHS: Record<FieldWidth, string> = {
    code: 'max-w-28',
    short: 'max-w-56',
    medium: 'max-w-md',
    long: 'max-w-2xl',
};
