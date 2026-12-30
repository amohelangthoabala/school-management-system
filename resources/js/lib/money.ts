/** "M1,250.00" */
export const money = (amount: number): string =>
    'M' +
    amount.toLocaleString('en-GB', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
