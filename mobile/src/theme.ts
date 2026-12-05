/**
 * Fundit Field design tokens.
 *
 * Read outdoors in strong sun with one hand: high contrast, large type, touch
 * targets of at least 52 dp. The brand blue is the Fundit logo's, deepened so
 * white text on it stays readable; amber means work is
 * waiting on the tablet; red means a reviewer sent an application back.
 */
export const colors = {
  primary: "#0A5CB8", // header, buttons, emphasis: the logo's blue deepened, white on it is 6.4:1
  primaryDeep: "#073F80",
  onPrimaryMuted: "#CFE3F8", // secondary text on the header
  action: "#0A5CB8",
  actionWash: "#E5F0FC",
  skyMid: "#B9D6F6", // the sign-in screen's waves
  skyWash: "#E2EEFB",
  paper: "#FFFFFF",
  mist: "#F4F6FA", // screen background
  tile: "#EEF1F6", // icon tiles, read-only boxes
  line: "#DCE1EA",
  ink: "#141B2D",
  slate: "#525C70", // secondary text, 6.7:1 on white
  placeholder: "#8A93A6",
  success: "#1F7A4D",
  successWash: "#E3F2EA",
  successStrong: "#15803D", // the "all sent" bar: white on it is 5:1
  amber: "#F2A93B",
  amberWash: "#FFF4E0",
  amberInk: "#7A4A00",
  amberStrong: "#B45309", // the "waiting" bar
  offline: "#454B57", // the "offline" bar
  red: "#B42318",
  redStrong: "#D92D20",
  redWash: "#FDECEA",
  slateWash: "#E6E9EF",
} as const;

export const fonts = {
  display: "PlusJakartaSans_700Bold",
  displayHeavy: "PlusJakartaSans_800ExtraBold",
  body: "Inter_400Regular",
  bodyMedium: "Inter_500Medium",
  bodySemi: "Inter_600SemiBold",
  bodyBold: "Inter_700Bold",
} as const;

export const type = {
  caption: { fontFamily: fonts.bodyMedium, fontSize: 14, lineHeight: 20 },
  body: { fontFamily: fonts.body, fontSize: 17, lineHeight: 25 },
  bodyBold: { fontFamily: fonts.bodySemi, fontSize: 17, lineHeight: 25 },
  label: { fontFamily: fonts.bodySemi, fontSize: 15, lineHeight: 20 },
  /** Small headings over groups, like "APPLICANT" on a lead. */
  overline: { fontFamily: fonts.bodySemi, fontSize: 14, lineHeight: 18, letterSpacing: 0.6 },
  title: { fontFamily: fonts.display, fontSize: 20, lineHeight: 26 },
  heading: { fontFamily: fonts.display, fontSize: 26, lineHeight: 32 },
  display: { fontFamily: fonts.displayHeavy, fontSize: 34, lineHeight: 40 },
  /** Figures: counts on tiles and counters. */
  figure: { fontFamily: fonts.display, fontSize: 30, lineHeight: 36 },
} as const;

export const space = { xs: 4, sm: 8, md: 12, lg: 16, xl: 24, xxl: 32 } as const;

/** Minimum touch target: larger than Android's 48 dp, for gloves and rain. */
export const TOUCH = 52;

export const radius = { sm: 8, md: 14, lg: 20, xl: 28, pill: 999 } as const;

/** On a tablet, content keeps a phone-like reading width, centred. */
export const MAX_WIDTH = 720;
