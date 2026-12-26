import { expect, it } from 'vitest';
import { fee, pasted, toLines, toTable } from './packages';

it('reads what someone copied from Excel, and writes it back', () => {
    expect(pasted('Price up to\tFee\n$300,000\t$600\n350000 650')).toEqual([{ mark: '300000', fee: '600', social: '' }, { mark: '350000', fee: '650', social: '' }]);
    expect(pasted('90\n3220 120')).toEqual([{ mark: '', fee: '90', social: '' }, { mark: '3220', fee: '120', social: '' }]);
    expect(toTable(toLines([{ upto: 300000, amount: 60000 }, { upto: 500000, amount: 65050 }]), 'homes', false)).toBe('300000\t600\n500000\t650.5');
    expect(toTable(toLines([{ amount: 9000 }, { postcode: '3220', amount: 12000 }]), 'postcodes', false)).toBe('90\n3220\t120');
    expect(toTable([{ mark: '', fee: '20', social: '' }, { mark: '', fee: '', social: '' }], 'one', false)).toBe('20');
});

it('tries a price as the server counts it', () => {
    const lines = [{ mark: '500,000', fee: '650', social: '' }, { mark: '300000', fee: '600', social: '' }];
    expect(fee(lines, 250000, false, false)).toBe(600);
    expect(fee(lines, 300001, false, false)).toBe(650);
    expect(fee(lines, 900000, false, false)).toBe(650);
    expect(fee([{ mark: '500000', fee: '0.08', social: '0.06' }], 400000, true, false)).toBe(700);
    expect(fee([{ mark: '500000', fee: '0.08', social: '0.06' }], 400000, true, true)).toBe(560);
    expect(fee([], 400000, false, false)).toBeNull();
});
