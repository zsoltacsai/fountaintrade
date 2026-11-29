export const contactEmail = 'contact@zsoltacsai.com';

export const contactHref = `mailto:${contactEmail}`;

export const focusRing =
    'outline-none focus-visible:ring-2 focus-visible:ring-foreground focus-visible:ring-offset-2 focus-visible:ring-offset-brand-surface';

export const focusRingOnBrand =
    'outline-none focus-visible:ring-2 focus-visible:ring-brand-accent focus-visible:ring-offset-2 focus-visible:ring-offset-brand';

const pillBase =
    'inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-full px-6 text-sm font-medium whitespace-nowrap transition-colors [&_svg]:size-4';

export const pill = {
    brand: `${pillBase} bg-brand text-brand-foreground hover:bg-brand/90 ${focusRing}`,
    outline: `${pillBase} border border-border bg-brand-card text-foreground hover:bg-brand-surface ${focusRing}`,
    accentOnBrand: `${pillBase} bg-brand-accent text-brand-accent-foreground hover:bg-brand-accent/90 ${focusRingOnBrand}`,
    outlineOnBrand: `${pillBase} border border-brand-foreground/30 text-brand-foreground hover:bg-brand-foreground/10 ${focusRingOnBrand}`,
};

export const sectionIds = {
    content: 'content',
    features: 'features',
    pricing: 'pricing',
    trust: 'trust',
    contact: 'contact',
} as const;
