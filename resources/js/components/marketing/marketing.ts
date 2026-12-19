import { home } from '@/routes';

export const contactEmail = 'contact@zsoltacsai.com';

export const contactHref = `mailto:${contactEmail}`;

export const siteDomain = 'vendolum.com';

export const focusRing =
    'outline-none focus-visible:ring-2 focus-visible:ring-brand-accent focus-visible:ring-offset-2 focus-visible:ring-offset-brand-surface';

export const focusRingOnBrand =
    'outline-none focus-visible:ring-2 focus-visible:ring-brand-foreground focus-visible:ring-offset-2 focus-visible:ring-offset-brand';

export const card =
    'rounded-2xl border border-brand-line bg-brand-card shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_32px_-16px_rgba(15,23,42,0.12)] dark:shadow-none';

const buttonBase =
    'inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-full px-5 text-sm font-medium whitespace-nowrap transition-colors [&_svg]:size-4';

export const button = {
    primary: `${buttonBase} bg-brand-accent text-brand-accent-foreground hover:bg-brand-accent-hover ${focusRing}`,
    primaryOnBrand: `${buttonBase} bg-brand-accent text-brand-accent-foreground hover:bg-brand-accent-hover ${focusRingOnBrand}`,
    outline: `${buttonBase} border border-brand-line bg-brand-card text-brand-ink hover:bg-brand-surface ${focusRing}`,
    outlineOnBrand: `${buttonBase} border border-brand-foreground/25 text-brand-foreground hover:bg-brand-foreground/10 ${focusRingOnBrand}`,
};

export const sectionIds = {
    content: 'content',
    features: 'features',
    how: 'how',
    pricing: 'pricing',
    trust: 'trust',
    faq: 'faq',
    contact: 'contact',
} as const;

export const navAnchors = [
    { id: sectionIds.features, label: 'welcome.nav.features' },
    { id: sectionIds.how, label: 'welcome.nav.how' },
    { id: sectionIds.pricing, label: 'welcome.nav.pricing' },
    { id: sectionIds.trust, label: 'welcome.nav.trust' },
    { id: sectionIds.faq, label: 'welcome.nav.faq' },
] as const;

export const sectionHref = (id: string): string => `${home().url}#${id}`;
