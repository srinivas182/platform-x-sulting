/** What a small price change does to profit, if the same amount is sold. */
export function priceEffect(sales: number, marginPercent: number, changePercent: number) {
    const profit = (sales * marginPercent) / 100;
    const gain = (sales * changePercent) / 100;
    return { profit, gain, rise: profit > 0 ? (gain / profit) * 100 : 0 };
}

/** Slider stops for yearly sales, close together where small businesses sit. */
export const salesStops = [1, 2, 3, 5, 8, 10, 15, 20, 30, 40, 50, 60, 80, 100, 150, 200, 300, 500].map((m) => m * 1_000_000);

export const million = (value: number) => (value >= 1_000_000 ? `R${(value / 1_000_000).toFixed(2).replace(/\.?0+$/, '')} million` : 'R' + Math.round(value).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ','));
