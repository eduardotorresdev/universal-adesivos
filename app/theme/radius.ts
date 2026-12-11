/** Border radius — portado de `ua.css`. */
export const radius = {
  card: 12, // --ua-r-card
  btn: 10, // --ua-r-btn
  img: 10, // --ua-r-img
  sheet: 18, // --ua-r-sheet
  pill: 999, // --ua-pill
} as const;

export type RadiusToken = keyof typeof radius;
