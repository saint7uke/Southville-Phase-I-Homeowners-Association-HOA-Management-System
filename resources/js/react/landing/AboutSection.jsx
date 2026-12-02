import React from 'react';
import { useLocale } from '../LocaleContext';

export default function AboutSection({ statistics = {} }) {
    const { t } = useLocale();
    const counts = [
        { value: statistics.residents ?? 0, label: 'Residents' },
        { value: statistics.households ?? 0, label: 'Households' },
    ];
    const statements = [
        { label: 'Community support', description: 'Contact the HOA office during posted service hours' },
        { label: 'Resident focused', description: 'Services for our community' },
    ];

    return <section id="about" className="hoa-section hoa-about" aria-labelledby="about-title">
        <div className="hoa-container">
            <div className="hoa-about-copy" data-reveal-group>
                <div data-reveal><p className="hoa-eyebrow"><span /> {t('About the association')}</p><h2 id="about-title">{t('A community built on participation and trust.')}</h2></div>
                <div data-reveal className="hoa-rich-copy"><p>{t('The Southville Phase I Homeowners Association supports a well-managed neighborhood where residents stay informed, participate in community life, and receive dependable service.')}</p><p>{t('Our information system brings essential HOA transactions closer to every household while helping officers maintain accurate and accountable records.')}</p></div>
            </div>
            <dl className="hoa-stats" data-reveal-group aria-label={t('Community statistics')}>
                {counts.map(stat => <div data-reveal key={stat.label}><dt data-counter={stat.value}>{stat.value}</dt><dd>{t(stat.label)}</dd></div>)}
                {statements.map(stat => <div data-reveal className="hoa-stats-statement" key={stat.label}><dt>{t(stat.label)}</dt><dd>{t(stat.description)}</dd></div>)}
            </dl>
        </div>
    </section>;
}
