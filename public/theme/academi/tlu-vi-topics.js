// This file is part of Moodle - http://moodle.org/

document.addEventListener('DOMContentLoaded', () => {
    // Some migrated courses saved the old English defaults as literal section names.
    const selector = '.courseindex [data-for="section_title"], .course-content .sectionname';
    const translate = (root) => {
        const labels = root.matches(selector) ? [root] : root.querySelectorAll(selector);
        for (const label of labels) {
            const walker = document.createTreeWalker(label, NodeFilter.SHOW_TEXT);
            for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                const match = node.nodeValue.match(/^(\s*)Topic (\d+)(\s*)$/);
                if (match) {
                    node.nodeValue = `${match[1]}Chủ đề ${match[2]}${match[3]}`;
                }
            }
        }
    };
    for (const root of document.querySelectorAll('.courseindex, .course-content')) {
        translate(root);
        new MutationObserver((changes) => {
            for (const change of changes) {
                for (const node of change.addedNodes) {
                    if (node.nodeType === Node.ELEMENT_NODE) {
                        translate(node);
                    } else if (node.parentElement?.closest(selector)) {
                        translate(node.parentElement.closest(selector));
                    }
                }
            }
        }).observe(root, {childList: true, subtree: true});
    }
});
