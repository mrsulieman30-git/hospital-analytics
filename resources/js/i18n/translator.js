import { corePhrases, corePatterns } from './core';
import { pharmacyPhrases, receptionPhrases } from './pharmacy';
import { emergencyPhrases, inpatientPhrases, laboratoryPhrases, laboratoryPatterns } from './departments';

const ALL_PHRASES = {
    ...corePhrases,
    ...pharmacyPhrases,
    ...receptionPhrases,
    ...emergencyPhrases,
    ...inpatientPhrases,
    ...laboratoryPhrases,
};

// Pre-compute case-insensitive lookup map
const PHRASE_LOWER_MAP = new Map();
for (const [en, so] of Object.entries(ALL_PHRASES)) {
    const clean = en.trim();
    if (clean !== '') {
        PHRASE_LOWER_MAP.set(clean, so);
        PHRASE_LOWER_MAP.set(clean.toLowerCase(), so);
    }
}

const ALL_PATTERNS = [...corePatterns, ...laboratoryPatterns];

const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'TEXTAREA', 'CODE', 'PRE', 'SVG', 'PATH', 'NOSCRIPT']);

export function translatePhrase(raw, targetLocale) {
    if (targetLocale !== 'so' || typeof raw !== 'string') {
        return raw;
    }

    const trimmed = raw.trim();
    if (trimmed === '' || trimmed.length > 260) {
        return raw;
    }

    const lead = raw.slice(0, raw.indexOf(trimmed));
    const trail = raw.slice(raw.indexOf(trimmed) + trimmed.length);

    const exact = PHRASE_LOWER_MAP.get(trimmed) ?? PHRASE_LOWER_MAP.get(trimmed.toLowerCase());
    if (exact) {
        return lead + exact + trail;
    }

    for (const { re, fn } of ALL_PATTERNS) {
        const match = trimmed.match(re);
        if (match) {
            return lead + fn(match) + trail;
        }
    }

    return raw;
}

export function applyTranslationsToTree(root, targetLocale) {
    if (!root) {
        return;
    }

    const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT, {
        acceptNode(node) {
            if (node.nodeType === Node.ELEMENT_NODE) {
                if (SKIP_TAGS.has(node.tagName) || node.hasAttribute('data-no-translate')) {
                    return NodeFilter.FILTER_REJECT;
                }
                return NodeFilter.FILTER_ACCEPT;
            }
            const parent = node.parentElement;
            if (!parent || SKIP_TAGS.has(parent.tagName) || parent.closest('[data-no-translate]')) {
                return NodeFilter.FILTER_REJECT;
            }
            return (node.nodeValue && node.nodeValue.trim().length > 0)
                ? NodeFilter.FILTER_ACCEPT
                : NodeFilter.FILTER_SKIP;
        },
    });

    const nodes = [];
    let current;
    while ((current = walk.nextNode())) {
        nodes.push(current);
    }

    for (const node of nodes) {
        if (node.nodeType === Node.TEXT_NODE) {
            if (node._kaafiEn === undefined || (targetLocale === 'so' && node._kaafiTranslated !== undefined && node.nodeValue !== node._kaafiTranslated)) {
                node._kaafiEn = node.nodeValue;
            }

            if (targetLocale === 'en') {
                if (node.nodeValue !== node._kaafiEn) {
                    node.nodeValue = node._kaafiEn;
                }
                delete node._kaafiTranslated;
                continue;
            }

            if (targetLocale === 'so') {
                const translated = translatePhrase(node._kaafiEn, 'so');
                node._kaafiTranslated = translated;
                if (translated !== node.nodeValue) {
                    node.nodeValue = translated;
                }
            }
        } else if (node.nodeType === Node.ELEMENT_NODE) {
            translateAttr(node, 'placeholder', 'kaafiEnPlaceholder', targetLocale);
            translateAttr(node, 'title', 'kaafiEnTitle', targetLocale);
            translateAttr(node, 'aria-label', 'kaafiEnAria', targetLocale);
        }
    }
}

function translateAttr(el, attrName, dataKey, targetLocale) {
    const val = el.getAttribute(attrName);
    if (!val && !el.dataset[dataKey]) {
        return;
    }

    if (el.dataset[dataKey] === undefined) {
        el.dataset[dataKey] = val;
    }

    const orig = el.dataset[dataKey];
    if (targetLocale === 'en') {
        if (val !== orig) {
            el.setAttribute(attrName, orig);
        }
        return;
    }

    const translated = translatePhrase(orig, 'so');
    if (val !== translated) {
        el.setAttribute(attrName, translated);
    }
}

export { ALL_PHRASES };
