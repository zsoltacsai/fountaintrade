export const contactEmail = 'contact@zsoltacsai.com';

export const contactHref = `mailto:${contactEmail}`;

export const focusRing =
    'outline-none focus-visible:ring-2 focus-visible:ring-brand-ink focus-visible:ring-offset-2 focus-visible:ring-offset-brand-surface';

export const focusRingOnBrand =
    'outline-none focus-visible:ring-2 focus-visible:ring-brand-accent focus-visible:ring-offset-2 focus-visible:ring-offset-brand';

export const softShadow =
    'shadow-[0_16px_48px_-20px_rgba(3,35,19,0.18)] dark:shadow-none';

const buttonBase =
    'inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl px-5 text-sm font-semibold whitespace-nowrap transition-colors [&_svg]:size-4';

export const button = {
    accent: `${buttonBase} bg-brand-accent text-brand-accent-foreground hover:bg-brand-accent-soft ${focusRing}`,
    accentOnBrand: `${buttonBase} bg-brand-accent text-brand-accent-foreground hover:bg-brand-accent-soft ${focusRingOnBrand}`,
    dark: `${buttonBase} bg-brand text-brand-foreground hover:bg-brand-panel ${focusRing}`,
    outline: `${buttonBase} border border-brand-line bg-brand-card text-brand-ink hover:bg-brand-surface ${focusRing}`,
    outlineOnBrand: `${buttonBase} border border-brand-foreground/25 text-brand-foreground hover:bg-brand-foreground/10 ${focusRingOnBrand}`,
};

export const sectionIds = {
    content: 'content',
    features: 'features',
    pricing: 'pricing',
    trust: 'trust',
    contact: 'contact',
} as const;
