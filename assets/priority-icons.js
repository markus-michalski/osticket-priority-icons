/**
 * Priority Icons - JavaScript
 *
 * Replaces priority text labels with visual icons in osTicket Staff Panel.
 * Handles initial page load and PJAX navigation.
 *
 * @package    osTicket\Plugins\PriorityIcons
 * @author     Markus Michalski
 * @version    1.0.0
 */

(function (window, document) {
    'use strict';

    // =========================================================================
    // Configuration
    // =========================================================================

    /**
     * Plugin configuration from PHP (injected inline).
     *
     * @type {{priorities: {name: string, level: string, color: string}[],
     *         priorityColumns: number[], priorityLabel: string,
     *         iconStyle: 'circle'|'badge'|'dot', showTooltip: boolean, debug: boolean}}
     */
    const CONFIG = window.PriorityIconsConfig;
    if (!CONFIG) {
        return;
    }

    /**
     * Priorities by name.
     *
     * @type {Map<string, {name: string, level: string, color: string}>}
     */
    const PRIORITIES = new Map(CONFIG.priorities.map((priority) => [priority.name, priority]));

    // =========================================================================
    // Utility Functions
    // =========================================================================

    /**
     * Log debug messages if debug mode is enabled.
     *
     * @param {...*} args - Arguments to log
     */
    const log = (...args) => {
        if (CONFIG.debug) {
            console.log('[PriorityIcons]', ...args);
        }
    };

    /**
     * Check if element or any ancestor is already processed.
     * Prevents infinite recursion from MutationObserver re-processing
     * sr-only text inside priority-wrapper elements.
     *
     * @param {Element} element - Element to check
     * @returns {boolean} True if already processed
     */
    const isProcessed = (element) => {
        return !!element.closest('[data-priority-icon], .priority-wrapper, .sr-only');
    };

    /**
     * Mark element as processed with priority name.
     *
     * @param {Element} element - Element to mark
     * @param {string} priority - Priority name
     */
    const markProcessed = (element, priority) => {
        element.setAttribute('data-priority-icon', priority);
    };

    // =========================================================================
    // DOM Manipulation
    // =========================================================================

    /**
     * Create icon element for a priority.
     *
     * @param {{name: string, level: string, color: string}} priority - Priority
     * @returns {HTMLSpanElement} Icon element
     */
    const createIcon = (priority) => {
        const icon = document.createElement('span');
        icon.className = `priority-icon priority-icon--${CONFIG.iconStyle} priority-${priority.level}`;
        icon.setAttribute('aria-label', `Priority: ${priority.name}`);
        icon.style.setProperty('--priority-color', priority.color);

        if (CONFIG.iconStyle === 'badge') {
            icon.textContent = priority.name;
        } else if (CONFIG.showTooltip) {
            icon.dataset.tooltip = priority.name;
        }

        return icon;
    };

    /**
     * Replace a text node that contains the name of a priority with its icon.
     *
     * @param {Text} node - Text node to process
     * @returns {boolean} True if replacement was made
     */
    const processTextNode = (node) => {
        const priority = PRIORITIES.get(node.textContent.trim());
        const parent = node.parentElement;

        // Skip if already processed or no parent
        if (!priority || !parent || isProcessed(parent)) {
            return false;
        }

        // Create wrapper with icon and screen-reader text
        const wrapper = document.createElement('span');
        wrapper.className = 'priority-wrapper';
        wrapper.appendChild(createIcon(priority));

        // Screen-reader text (hidden visually but accessible)
        const srText = document.createElement('span');
        srText.className = 'sr-only';
        srText.textContent = priority.name;
        wrapper.appendChild(srText);

        // Replace the text node with wrapper
        node.parentNode.replaceChild(wrapper, node);
        markProcessed(wrapper, priority.name);

        // Apply background tint to parent table cell
        const td = wrapper.closest('td');
        if (td) {
            td.style.setProperty('--priority-color', priority.color);
            td.setAttribute('data-priority-cell', '');
        }

        log('Replaced:', priority.name);

        return true;
    };

    /**
     * Walk DOM tree and find text nodes with priority text.
     * Uses TreeWalker for efficient DOM traversal.
     *
     * @param {Element} root - Root element to start walking from
     */
    const walkAndReplace = (root) => {
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);

        // Collect nodes first (DOM modification during walk is problematic)
        const nodesToProcess = [];
        while (walker.nextNode()) {
            nodesToProcess.push(walker.currentNode);
        }

        // Process collected nodes
        let count = 0;
        nodesToProcess.forEach((node) => {
            if (processTextNode(node)) {
                count++;
            }
        });

        if (count > 0) {
            log(`Processed ${count} elements`);
        }
    };

    // =========================================================================
    // Main Functions
    // =========================================================================

    /**
     * Check if a header cell belongs to a priority column.
     * Headings of ticket queues are free text, there the server knows the column ids.
     * Other lists of the panel (help topics, emails) have fixed headings.
     *
     * @param {HTMLTableElement} table - Table of the header cell
     * @param {HTMLTableCellElement} th - Header cell
     * @returns {boolean} True for a priority column
     */
    const isPriorityColumn = (table, th) =>
        table.classList.contains('queue')
            ? CONFIG.priorityColumns.includes(Number(th.dataset.id))
            : th.textContent.trim() === CONFIG.priorityLabel;

    /**
     * Find the cells of the priority columns in lists.
     *
     * @returns {Element[]} Table cells
     */
    const findColumnCells = () => {
        const cells = [];

        document.querySelectorAll('table.list').forEach((table) => {
            if (!table.tHead) {
                return;
            }

            Array.from(table.tHead.rows)
                .flatMap((row) => Array.from(row.cells))
                .filter((th) => isPriorityColumn(table, th))
                .forEach((th) => {
                    Array.from(table.tBodies)
                        .flatMap((body) => Array.from(body.rows))
                        .forEach((row) => {
                            if (row.cells[th.cellIndex]) {
                                cells.push(row.cells[th.cellIndex]);
                            }
                        });
                });
        });

        return cells;
    };

    /**
     * Find the priority field of the ticket view.
     * Tables with custom fields are left out, their labels and values are free text.
     *
     * @returns {Element[]} Table cells
     */
    const findTicketCells = () => {
        const label = `${CONFIG.priorityLabel}:`;

        return Array.from(document.querySelectorAll('.ticket_info:not(.custom-data) tr'))
            .filter((row) => !row.closest('#ticket-preview_container'))
            .map((row) => Array.from(row.cells))
            .filter(([th, td]) => th && td && th.tagName === 'TH' && th.textContent.trim() === label)
            .map(([, td]) => td);
    };

    /**
     * Find the priority in the ticket preview: "Ticket State: Open — High".
     *
     * @returns {Element[]} Span elements
     */
    const findPreviewSpans = () =>
        Array.from(
            document.querySelectorAll(
                '#ticket-preview_container #preview > .ticket_info:first-of-type tr:first-child > td > span:nth-of-type(2)'
            )
        );

    /**
     * Remove the tint from cells whose icon is gone, e.g. after an inline edit.
     */
    const clearStaleCells = () => {
        document.querySelectorAll('td[data-priority-cell]').forEach((td) => {
            if (!td.querySelector('.priority-wrapper')) {
                td.removeAttribute('data-priority-cell');
                td.style.removeProperty('--priority-color');
            }
        });
    };

    /**
     * Main replacement function.
     * Replaces the text in priority fields only, other text can contain the same words.
     */
    const replacePriorities = () => {
        log('Scanning for priority fields...');

        clearStaleCells();
        [...findColumnCells(), ...findTicketCells(), ...findPreviewSpans()].forEach(walkAndReplace);
    };

    /**
     * Debounced version of replacePriorities for MutationObserver.
     * Prevents excessive calls during rapid DOM changes.
     *
     * @type {number|null}
     */
    let debounceTimeout = null;

    /**
     * Schedule a debounced replacement scan.
     *
     * @param {number} [delay=100] - Debounce delay in milliseconds
     */
    const scheduleReplacement = (delay = 100) => {
        if (debounceTimeout) {
            clearTimeout(debounceTimeout);
        }
        debounceTimeout = setTimeout(replacePriorities, delay);
    };

    // =========================================================================
    // Event Handlers
    // =========================================================================

    /**
     * Handle PJAX navigation completion.
     * Re-scans DOM after dynamic page loads.
     */
    const handlePjaxEnd = () => {
        log('PJAX navigation detected');
        // Small delay to ensure DOM is fully updated
        scheduleReplacement(50);
    };

    /**
     * Handle DOM mutations.
     * Re-scans when new nodes are added (backup for PJAX).
     * Ignores mutations from our own icon replacements to prevent loops.
     *
     * @param {MutationRecord[]} mutations - Array of mutation records
     */
    const handleMutations = (mutations) => {
        const hasRelevantNodes = mutations.some((mutation) => {
            for (const node of mutation.addedNodes) {
                // Skip our own injected nodes
                if (node.nodeType === Node.ELEMENT_NODE) {
                    if (node.classList && node.classList.contains('priority-wrapper')) {
                        continue;
                    }
                }
                // Any other added node is relevant
                if (node.nodeType === Node.ELEMENT_NODE || node.nodeType === Node.TEXT_NODE) {
                    return true;
                }
            }
            return false;
        });

        if (hasRelevantNodes) {
            scheduleReplacement(100);
        }
    };

    // =========================================================================
    // Initialization
    // =========================================================================

    /**
     * Initialize the plugin.
     * Sets up event handlers and performs initial replacement.
     */
    const init = () => {
        log('Initializing...');

        // Initial replacement
        replacePriorities();

        // PJAX support - osTicket uses jQuery PJAX
        if (typeof jQuery !== 'undefined') {
            jQuery(document).on('pjax:end', handlePjaxEnd);
            log('PJAX handler registered');
        }

        // MutationObserver as backup for dynamic content
        const observer = new MutationObserver(handleMutations);
        observer.observe(document.body, {
            childList: true,
            subtree: true,
        });
        log('MutationObserver registered');

        log('Initialized successfully');
    };

    // =========================================================================
    // Entry Point
    // =========================================================================

    // Wait for DOM ready, then initialize
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        // DOM already loaded (script loaded with defer)
        init();
    }
})(window, document);
