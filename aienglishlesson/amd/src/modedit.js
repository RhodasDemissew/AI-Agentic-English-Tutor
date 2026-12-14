/* GPL-3.0-or-later. Use the activity name as the creation heading. */
define([], function() {
    'use strict';

    return {init: function(config) {
        document.querySelectorAll('h1, h2, h3, .breadcrumb-item').forEach(function(element) {
            if (element.textContent.trim() === config.generatedheading) {
                var text = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
                while (text.nextNode()) {
                    if (text.currentNode.textContent.trim() === config.generatedheading) {
                        text.currentNode.textContent = text.currentNode.textContent.replace(config.generatedheading, config.name);
                    }
                }
            }
        });
        if (document.title.startsWith(config.generatedheading)) {
            document.title = config.name + document.title.slice(config.generatedheading.length);
        }
    }};
});
