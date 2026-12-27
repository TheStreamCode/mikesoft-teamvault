(function() {
    'use strict';

    const PDM = {
        FOLDER_MAX_EXPANDED_DEPTH: 3,
        state: {
            currentFolder: null,
            folders: [],
            files: [],
            folderTree: [],
            breadcrumb: [],
            searchQuery: '',
            isSearchMode: false,
            selectedFile: null,
            selectedFolder: null,
            selectedFiles: new Set(),
            hasRootRules: false,
            draggedItem: null,
            viewMode: 'grid',
            sortBy: 'display_name',
            sortOrder: 'ASC',
            isLoading: false,
            sidebarOpen: false,
            detailsOpen: false,
            storageStats: null,
            permissions: null,
            canManageRootRules: false,
            _loadSeq: 0,
            pagination: {
                page: 1,
                perPage: Number(mstvConfig.browserPerPage || 50),
                totalItems: 0,
                totalPages: 0,
                hasPrev: false,
                hasNext: false,
                fromItem: 0,
                toItem: 0,
            },
        },

        elements: {},

        init() {
            this.state.pagination.perPage = this.getStoredBrowserPerPage();
            this.cacheElements();

            if (!this.elements.content || !this.elements.folderTree || !this.elements.details) {
                return;
            }

            this._boundHideContextMenu = this.hideContextMenu.bind(this);
            this.syncPerPageSelect();
            this.syncSortOrderButton();
            this.syncUploadConstraints();
            this.bindEvents();
            this.loadBrowser();
        },

        isSidebarDrawerViewport() {
            return window.innerWidth <= 992;
        },

        isDetailsDrawerViewport() {
            // WordPress keeps a 160px admin menu beside the plugin. Switch the details
            // panel to a drawer before that reduced content viewport can cover toolbar actions.
            return window.innerWidth <= 1360;
        },

        cacheElements() {
            this.elements = {
                sidebar: document.getElementById('pdm-sidebar'),
                sidebarToggle: document.getElementById('pdm-sidebar-toggle'),
                sidebarClose: document.getElementById('pdm-sidebar-close'),
                folderTree: document.getElementById('pdm-folder-tree'),
                searchInput: document.getElementById('pdm-search-input'),
                newFolderBtn: document.getElementById('pdm-new-folder-btn'),
                breadcrumb: document.getElementById('pdm-breadcrumb'),
                compactLocation: document.getElementById('pdm-compact-location'),
                compactBack: document.getElementById('pdm-compact-back'),
                compactPath: document.getElementById('pdm-compact-path'),
                content: document.getElementById('pdm-content'),
                sortSelect: document.getElementById('pdm-sort-select'),
                perPageSelect: document.getElementById('pdm-per-page-select'),
                sortOrderBtn: document.getElementById('pdm-sort-order'),
                viewGridBtn: document.getElementById('pdm-view-grid'),
                viewListBtn: document.getElementById('pdm-view-list'),
                uploadBtn: document.getElementById('pdm-upload-btn'),
                exportBtn: document.getElementById('pdm-export-btn'),
                homePermissionsBtn: document.getElementById('pdm-home-permissions-btn'),
                bulkBar: document.getElementById('pdm-bulk-bar'),
                bulkCount: document.getElementById('pdm-bulk-count'),
                bulkClearBtn: document.getElementById('pdm-bulk-clear'),
                bulkDownloadBtn: document.getElementById('pdm-bulk-download'),
                bulkMoveBtn: document.getElementById('pdm-bulk-move'),
                bulkDeleteBtn: document.getElementById('pdm-bulk-delete'),
                uploadOverlay: document.getElementById('pdm-upload-overlay'),
                uploadOverlayClose: document.querySelector('#pdm-upload-overlay .pdm-upload-overlay-close'),
                uploadLimit: document.getElementById('pdm-upload-limit'),
                fileInput: document.getElementById('pdm-file-input'),
                details: document.getElementById('pdm-details'),
                modal: document.getElementById('pdm-modal'),
                modalContent: document.querySelector('#pdm-modal .pdm-modal-content'),
                modalTitle: document.getElementById('pdm-modal-title'),
                modalBody: document.getElementById('pdm-modal-body'),
                modalFooter: document.getElementById('pdm-modal-footer'),
                toastContainer: document.getElementById('pdm-toast-container'),
                previewModal: document.getElementById('pdm-preview-modal'),
                previewContainer: document.getElementById('pdm-preview-container'),
                previewTitle: document.getElementById('pdm-preview-title'),
                previewMeta: document.getElementById('pdm-preview-meta'),
                previewDownload: document.getElementById('pdm-preview-download'),
                filtersToggle: document.getElementById('pdm-filters-toggle'),
                filtersDropdown: document.getElementById('pdm-filters-dropdown'),
                filtersSort: document.querySelector('.pdm-filters-sort'),
                filtersPerPage: document.querySelector('.pdm-filters-per-page'),
                backdrop: null,
            };

            this.createBackdrop();
        },

        createBackdrop() {
            const existingBackdrop = document.getElementById('pdm-backdrop');
            if (existingBackdrop) {
                this.elements.backdrop = existingBackdrop;
                return;
            }

            const backdrop = document.createElement('div');
            backdrop.id = 'pdm-backdrop';
            backdrop.className = 'pdm-backdrop';
            backdrop.setAttribute('aria-hidden', 'true');
            document.body.appendChild(backdrop);
            this.elements.backdrop = backdrop;
        },

        isCompactLocationViewport() {
            return window.innerWidth <= 1500;
        },

        syncUploadConstraints() {
            const limitEl = this.elements.uploadLimit;
            if (!limitEl) return;

            const maxSize = Number(mstvConfig.maxFileSize || 0);
            if (maxSize > 0 && mstvConfig.i18n.uploadMaxSize) {
                limitEl.textContent = mstvConfig.i18n.uploadMaxSize.replace('%s', this.formatBytes(maxSize));
                limitEl.hidden = false;
            } else {
                limitEl.hidden = true;
            }
        },

        activeDialogElement() {
            if (this.elements.modal?.classList.contains('active')) {
                return this.elements.modal;
            }
            if (this.elements.previewModal?.classList.contains('active')) {
                return this.elements.previewModal;
            }
            if (this.elements.uploadOverlay?.classList.contains('active')) {
                return this.elements.uploadOverlay;
            }
            return null;
        },

        setBackgroundInert(dialog) {
            this.clearBackgroundInert();
            if (!dialog) return;

            const targets = [];
            let node = dialog;
            while (node && node.parentElement) {
                const parent = node.parentElement;
                Array.from(parent.children).forEach((sibling) => {
                    if (sibling === node || sibling.id === 'pdm-toast-container') return;
                    if (sibling.tagName === 'SCRIPT' || sibling.tagName === 'STYLE' || sibling.tagName === 'LINK') return;
                    sibling.inert = true;
                    targets.push(sibling);
                });
                node = parent;
            }
            this._inertElements = targets;
        },

        clearBackgroundInert() {
            (this._inertElements || []).forEach((el) => {
                el.inert = false;
            });
            this._inertElements = [];
        },

        syncDialogAccessibility() {
            const dialog = this.activeDialogElement();
            if (dialog) {
                this.setBackgroundInert(dialog);
            } else {
                this.clearBackgroundInert();
            }
        },

        trapFocus(event, container) {
            const focusable = Array.from(container.querySelectorAll(
                'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
            )).filter((el) => el.getClientRects().length > 0 || el === document.activeElement);

            if (focusable.length === 0) {
                event.preventDefault();
                container.focus();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            const active = document.activeElement;

            if (!focusable.includes(active)) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
                return;
            }

            if (event.shiftKey && active === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && active === last) {
                event.preventDefault();
                first.focus();
            }
        },

        renderCompactLocation() {
            const compact = this.elements.compactLocation;
            if (!compact) return;

            const isCompact = this.isCompactLocationViewport();
            compact.hidden = !isCompact || this.state.isSearchMode;
            if (!isCompact || this.state.isSearchMode) return;

            const items = this.state.breadcrumb || [];
            const rootLabel = mstvConfig.i18n.rootFolder;
            let path = rootLabel;
            if (items.length > 0) {
                const narrow = window.innerWidth < 600;
                const names = narrow && items.length > 1
                    ? `… / ${items[items.length - 1].name}`
                    : items.map((item) => item.name).join(' / ');
                path = `${rootLabel} / ${names}`;
            }

            if (this.elements.compactPath) {
                this.elements.compactPath.textContent = path;
            }
            if (this.elements.compactBack) {
                this.elements.compactBack.disabled = this.state.currentFolder === null || items.length === 0;
            }
        },

        bindEvents() {
            this.elements.sidebarToggle?.addEventListener('click', () => this.toggleSidebar());
            this.elements.sidebarClose?.addEventListener('click', () => {
                this.closeSidebar();
                this.elements.sidebarToggle?.focus();
            });
            
            const sidebarHeader = this.elements.sidebar?.querySelector('.pdm-sidebar-header');
            sidebarHeader?.addEventListener('click', (e) => {
                if (e.target.closest('.pdm-btn')) return;
                if (!this.isSidebarDrawerViewport()) return;
                this.toggleSidebar();
            });

            this.elements.newFolderBtn?.addEventListener('click', () => this.showNewFolderModal());
            this.elements.searchInput?.addEventListener('input', this.debounce((e) => this.search(e.target.value), 300));
            this.elements.searchInput?.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    this.search(this.elements.searchInput.value);
                    if (this.isSidebarDrawerViewport()) {
                        this.closeSidebar();
                    }
                }
            });
            this.elements.compactBack?.addEventListener('click', () => {
                const items = this.state.breadcrumb || [];
                const parentId = items.length > 1 ? items[items.length - 2].id : null;
                this.loadBrowser(parentId, 1, { clearSearchInput: true });
            });
            this.elements.bulkClearBtn?.addEventListener('click', () => this.clearSelection());
            this.elements.sortSelect?.addEventListener('change', (e) => this.updateSort(e.target.value));
            this.elements.perPageSelect?.addEventListener('change', (e) => this.updatePerPage(e.target.value));
            this.elements.sortOrderBtn?.addEventListener('click', () => this.toggleSortOrder());
            this.elements.viewGridBtn?.addEventListener('click', () => this.setViewMode('grid'));
            this.elements.viewListBtn?.addEventListener('click', () => this.setViewMode('list'));
            this.elements.uploadBtn?.addEventListener('click', () => this.showUploadOverlay());
            this.elements.exportBtn?.addEventListener('click', () => this.showExportModal());
            this.elements.homePermissionsBtn?.addEventListener('click', () => {
                this.openFolderPermissions(0, mstvConfig.i18n.rootFolder);
            });
            this.elements.bulkDeleteBtn?.addEventListener('click', () => this.bulkDeleteFiles());
            this.elements.bulkMoveBtn?.addEventListener('click', () => this.bulkMoveFiles());
            this.elements.bulkDownloadBtn?.addEventListener('click', () => this.bulkDownloadFiles());
            this.elements.uploadOverlay?.addEventListener('click', (e) => {
                if (e.target === this.elements.uploadOverlay) this.hideUploadOverlay();
            });
            this.elements.uploadOverlayClose?.addEventListener('click', () => this.hideUploadOverlay());
            this.elements.fileInput?.addEventListener('change', (e) => this.handleFileSelect(e.target.files));

            this.elements.uploadOverlay?.querySelector('.pdm-btn-primary')?.addEventListener('click', () => {
                this.elements.fileInput?.click();
            });

            document.querySelectorAll('.pdm-modal-close, .pdm-modal-backdrop').forEach(el => {
                el.addEventListener('click', () => this.hideModal());
            });

            this.elements.previewModal?.querySelector('.pdm-preview-backdrop')?.addEventListener('click', () => this.hidePreview());
            this.elements.previewModal?.querySelector('.pdm-preview-close')?.addEventListener('click', () => this.hidePreview());

            this.elements.backdrop?.addEventListener('click', () => this.closeMobilePanels());

            this.elements.filtersToggle?.addEventListener('click', (e) => {
                e.stopPropagation();
                this.toggleFiltersDropdown();
            });

            this.elements.filtersSort?.addEventListener('change', (e) => {
                this.updateSort(e.target.value);
                if (this.elements.sortSelect) {
                    this.elements.sortSelect.value = e.target.value;
                }
            });

            this.elements.filtersPerPage?.addEventListener('change', (e) => {
                this.updatePerPage(e.target.value);
                if (this.elements.perPageSelect) {
                    this.elements.perPageSelect.value = e.target.value;
                }
            });

            window.addEventListener('resize', this.debounce(() => {
                if (!this.isSidebarDrawerViewport()) {
                    this.closeSidebar();
                }
                this.renderCompactLocation();
            }, 150));

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Tab') {
                    const activeDialog = this.activeDialogElement();
                    if (activeDialog) {
                        this.trapFocus(e, activeDialog);
                    }
                    return;
                }

                if (e.key === 'Escape') {
                    const hadContextMenu = Boolean(document.querySelector('.context-menu'));
                    if (hadContextMenu) {
                        this.hideContextMenu(true);
                    }
                    this.closeMobilePanels();
                    this.elements.filtersDropdown?.classList.remove('active');
                    this.elements.filtersToggle?.setAttribute('aria-expanded', 'false');
                    this.hideModal();
                    this.hidePreview();
                    this.hideUploadOverlay();
                }
            });

            document.addEventListener('click', (e) => {
                if (!e.target.closest('.pdm-toolbar-filters') && !e.target.closest('.pdm-toolbar-filters-dropdown')) {
                    this.elements.filtersDropdown?.classList.remove('active');
                    this.elements.filtersToggle?.setAttribute('aria-expanded', 'false');
                }
            });

            document.addEventListener('dragover', (e) => {
                if (this.state.draggedItem) {
                    e.preventDefault();
                    return;
                }

                if (!this.isExternalFileDrag(e)) {
                    return;
                }

                e.preventDefault();
                this.elements.uploadOverlay?.classList.add('active');
                this.elements.uploadOverlay?.querySelector('.pdm-upload-dropzone')?.classList.add('drag-over');
            });

            document.addEventListener('dragleave', (e) => {
                if (this.state.draggedItem || !this.isExternalFileDrag(e)) {
                    return;
                }

                if (e.relatedTarget === null || !document.body.contains(e.relatedTarget)) {
                    this.hideUploadOverlay();
                }
            });

            document.addEventListener('drop', (e) => {
                if (this.state.draggedItem) {
                    this.clearDropTargets();
                    this.state.draggedItem = null;
                    return;
                }

                if (!this.isExternalFileDrag(e)) {
                    return;
                }

                e.preventDefault();
                this.hideUploadOverlay();
                if (e.dataTransfer?.files?.length) {
                    this.handleFileSelect(e.dataTransfer.files);
                }
            });

            this.elements.folderTree?.addEventListener('click', (e) => {
                const toggle = e.target.closest('.pdm-folder-toggle');
                if (!toggle) return;
                e.stopPropagation();
                const folderItem = toggle.closest('.pdm-folder-item');
                if (!folderItem) return;
                const expanded = item => item.getAttribute('aria-expanded') === 'true';
                this.setTreeNodeExpanded(folderItem, !expanded(folderItem));
            });
        },

        async loadBrowser(folderId = null, page = 1, options = {}) {
            if (options.clearSearchInput && this.elements.searchInput) {
                this.elements.searchInput.value = '';
            }

            const seq = ++this.state._loadSeq;
            this.state.isLoading = true;
            this.state.isSearchMode = false;
            this.state.searchQuery = '';
            this.state.currentFolder = folderId;
            this.state.draggedItem = null;
            this.state.selectedFile = null;
            this.state.selectedFolder = null;
            this.clearDetails();
            this.renderContent();

            try {
                const params = new URLSearchParams({
                    folder_id: folderId || '',
                    order_by: this.state.sortBy,
                    order: this.state.sortOrder,
                    page: String(page),
                    per_page: String(this.state.pagination.perPage),
                });

                const response = await this.apiGet(`browser?${params}`);

                if (seq !== this.state._loadSeq) return;

                if (response.success) {
                    this.state.folders = response.data.folders;
                    this.state.files = response.data.files;
                    this.state.folderTree = response.data.folder_tree;
                    this.state.breadcrumb = response.data.breadcrumb;
                    this.state.storageStats = response.data.storage_stats;
                    this.state.permissions = response.data.permissions || null;
                    this.state.canManageRootRules = response.data.can_manage_root_rules === true;
                    this.state.hasRootRules = response.data.has_root_rules === true;
                    this.state.pagination = this.normalizePagination(response.data.pagination);
                    this.syncPerPageSelect();

                    this.renderFolderTree();
                    this.renderBreadcrumb();
                    this.renderStorageIndicator();
                    this.applyToolbarPermissions();
                    if (this.elements.details?.classList.contains('pdm-details--empty')) {
                        this.renderDetailsPlaceholder();
                    }
                    if (this.isSidebarDrawerViewport()) {
                        this.closeSidebar();
                    }
                }
            } catch (error) {
                // Do not leave the previous folder's items visible under the
                // new folder heading when the request fails.
                if (seq === this.state._loadSeq) {
                    this.state.folders = [];
                    this.state.files = [];
                    this.state.pagination = this.normalizePagination({
                        page: 1,
                        per_page: this.state.pagination.perPage,
                        total_items: 0,
                        total_pages: 0,
                    });
                }
                this.showToast(mstvConfig.i18n.errorGeneric, 'error');
                console.error('Load browser error:', error);
            } finally {
                if (seq === this.state._loadSeq) {
                    this.state.isLoading = false;
                    this.renderContent();
                }
            }
        },

        renderFolderTree() {
            const isRootActive = this.state.currentFolder === null;
            const html = `
                <div class="pdm-folder-item pdm-folder-item--root ${isRootActive ? 'active' : ''}" data-folder-id="" role="treeitem" aria-level="1" aria-selected="${isRootActive}" tabindex="${isRootActive ? '0' : '-1'}">
                    <span class="pdm-folder-spacer"></span>
                    ${PDMIcons.svg('house', 18, '', 2)}
                    <span class="pdm-folder-name">${mstvConfig.i18n.rootFolder}</span>
                    ${this.folderRulesBadge({ has_rules: this.state.hasRootRules })}
                </div>
                ${this.buildFolderTreeHtml(this.state.folderTree)}
            `;
            this.elements.folderTree.innerHTML = html;

            this.elements.folderTree.querySelectorAll('.pdm-folder-item').forEach(el => {
                const activate = () => {
                    const folderId = el.dataset.folderId;
                    this.loadBrowser(folderId ? parseInt(folderId, 10) : null, 1, { clearSearchInput: true });
                };

                el.addEventListener('click', (e) => {
                    e.preventDefault();
                    activate();
                });

                el.addEventListener('keydown', (e) => this.handleTreeKeydown(e, el));

                el.addEventListener('focus', () => {
                    this.elements.folderTree.querySelectorAll('.pdm-folder-item').forEach((item) => {
                        item.tabIndex = item === el ? 0 : -1;
                    });
                });

                el.addEventListener('contextmenu', (e) => {
                    e.preventDefault();
                    const folderId = el.dataset.folderId;
                    this.showFolderContextMenu(e, folderId ? parseInt(folderId) : null);
                });

                el.addEventListener('dragover', (e) => {
                    if (!this.state.draggedItem || this.state.draggedItem.type !== 'files') return;
                    e.preventDefault();
                    el.classList.add('pdm-drop-target');
                });

                el.addEventListener('dragleave', () => {
                    el.classList.remove('pdm-drop-target');
                });

                el.addEventListener('drop', (e) => {
                    if (!this.state.draggedItem || this.state.draggedItem.type !== 'files') return;

                    e.preventDefault();
                    e.stopPropagation();
                    el.classList.remove('pdm-drop-target');

                    const folderId = el.dataset.folderId ? parseInt(el.dataset.folderId, 10) : null;
                    this.handleInternalFileDrop(folderId);
                });
            });

        },

        visibleTreeItems() {
            return Array.from(this.elements.folderTree.querySelectorAll('.pdm-folder-item'))
                .filter((item) => item.offsetParent !== null);
        },

        setTreeNodeExpanded(item, expanded) {
            const toggle = item.querySelector(':scope > .pdm-folder-toggle');
            if (!toggle) return;
            toggle.classList.toggle('collapsed', !expanded);
            const children = item.nextElementSibling;
            if (children && children.classList.contains('pdm-folder-children')) {
                children.style.display = expanded ? 'block' : 'none';
            }
            item.setAttribute('aria-expanded', String(expanded));
        },

        handleTreeKeydown(e, item) {
            const key = e.key;
            if (key === 'Enter' || key === ' ') {
                e.preventDefault();
                const folderId = item.dataset.folderId;
                this.loadBrowser(folderId ? parseInt(folderId, 10) : null, 1, { clearSearchInput: true });
                return;
            }

            if (key === 'ArrowDown' || key === 'ArrowUp' || key === 'Home' || key === 'End') {
                e.preventDefault();
                const items = this.visibleTreeItems();
                if (!items.length) return;
                const index = items.indexOf(item);
                let next = index;
                if (key === 'Home') next = 0;
                else if (key === 'End') next = items.length - 1;
                else if (key === 'ArrowDown') next = Math.min(items.length - 1, index + 1);
                else next = Math.max(0, index - 1);
                items[next]?.focus();
                return;
            }

            if (key === 'ArrowRight') {
                const children = item.nextElementSibling;
                if (!children || !children.classList.contains('pdm-folder-children')) return;
                e.preventDefault();
                if (item.getAttribute('aria-expanded') === 'false') {
                    this.setTreeNodeExpanded(item, true);
                } else {
                    children.querySelector('.pdm-folder-item')?.focus();
                }
                return;
            }

            if (key === 'ArrowLeft') {
                const children = item.nextElementSibling;
                e.preventDefault();
                if (children && children.classList.contains('pdm-folder-children') && item.getAttribute('aria-expanded') === 'true') {
                    this.setTreeNodeExpanded(item, false);
                    return;
                }
                const depth = parseInt(item.dataset.depth || '0', 10);
                if (depth <= 0) return;
                let prev = item.previousElementSibling;
                while (prev) {
                    if (prev.classList.contains('pdm-folder-item') && parseInt(prev.dataset.depth || '0', 10) === depth - 1) {
                        prev.focus();
                        return;
                    }
                    prev = prev.previousElementSibling;
                }
                this.elements.folderTree.querySelector('.pdm-folder-item--root')?.focus();
                return;
            }

            if (key === 'ContextMenu' || (e.shiftKey && key === 'F10')) {
                e.preventDefault();
                const folderId = item.dataset.folderId;
                this.showFolderContextMenu(e, folderId ? parseInt(folderId, 10) : null);
            }
        },

        buildFolderTreeHtml(folders, level = 0) {
            if (!folders || folders.length === 0) return '';

            return folders.map(folder => {
                const isActive = this.state.currentFolder === folder.id;
                const hasChildren = folder.has_children;
                const isDeep = level >= this.FOLDER_MAX_EXPANDED_DEPTH;
                const expanded = !isDeep;
                const childrenCount = hasChildren ? this.countDescendants(folder) : 0;
                
                let html = `
                    <div class="pdm-folder-item ${isActive ? 'active' : ''}" data-folder-id="${folder.id}" data-depth="${level}" role="treeitem" aria-level="${level + 2}" aria-selected="${isActive}" ${hasChildren ? `aria-expanded="${expanded}"` : ''} tabindex="${isActive ? '0' : '-1'}">
                        ${hasChildren ? `
                            <span class="pdm-folder-toggle ${expanded ? '' : 'collapsed'}" title="${expanded ? mstvConfig.i18n.collapse : mstvConfig.i18n.expand}" aria-hidden="true">
                                ${PDMIcons.svg('chevron-down', 12, '', 2)}
                            </span>
                        ` : '<span class="pdm-folder-spacer"></span>'}
                        ${PDMIcons.svg('folder', 18, '', 2)}
                        <span class="pdm-folder-name">${this.escapeHtml(folder.name)}</span>
                        ${this.folderRulesBadge(folder)}
                        ${isDeep && childrenCount > 0 ? `<span class="pdm-folder-count">+${childrenCount}</span>` : ''}
                    </div>
                `;

                if (hasChildren) {
                    html += `<div class="pdm-folder-children" role="group" style="display: ${expanded ? 'block' : 'none'};">`;
                    html += this.buildFolderTreeHtml(folder.children, level + 1);
                    html += `</div>`;
                }

                return html;
            }).join('');
        },

        folderRulesBadge(folder) {
            if (!folder || !folder.has_rules) return '';
            const label = mstvConfig.i18n.folderRestricted;
            return `<span class="pdm-folder-badge" title="${this.escapeHtml(label)}" aria-label="${this.escapeHtml(label)}">${PDMIcons.svg('lock', 12, '', 2)}</span>`;
        },

        countDescendants(folder) {
            if (!folder.children || folder.children.length === 0) return 0;
            let count = folder.children.length;
            folder.children.forEach(child => {
                count += this.countDescendants(child);
            });
            return count;
        },

        renderBreadcrumb() {
            const items = this.state.breadcrumb;
            const maxItems = window.innerWidth < 600 ? 2 : items.length;
            const showTruncated = items.length > maxItems + 1;

            let html = `
                <a href="#" class="pdm-breadcrumb-item ${this.state.currentFolder === null ? 'current' : ''}" data-folder-id="">
                    ${PDMIcons.svg('house', 16, '', 2)}
                    <span>${mstvConfig.i18n.rootFolder}</span>
                </a>
            `;

            if (showTruncated && items.length > 2) {
                html += `<span class="pdm-breadcrumb-separator">/</span>`;
                html += `<span class="pdm-breadcrumb-item truncated">...</span>`;
                const lastItem = items[items.length - 1];
                html += `<span class="pdm-breadcrumb-separator">/</span>`;
                html += `<a href="#" class="pdm-breadcrumb-item current" data-folder-id="${lastItem.id}">`;
                html += `<span>${this.escapeHtml(lastItem.name)}</span></a>`;
            } else {
                items.forEach((item, index) => {
                    const isLast = index === items.length - 1;
                    html += `
                        <span class="pdm-breadcrumb-separator">/</span>
                        <a href="#" class="pdm-breadcrumb-item ${isLast ? 'current' : ''}" data-folder-id="${item.id}">
                            <span>${this.escapeHtml(item.name)}</span>
                        </a>
                    `;
                });
            }

            this.elements.breadcrumb.innerHTML = html;

            this.elements.breadcrumb.querySelectorAll('.pdm-breadcrumb-item').forEach(el => {
                el.addEventListener('click', (e) => {
                    e.preventDefault();
                    if (el.classList.contains('truncated')) return;
                    const folderId = el.dataset.folderId;
                    this.loadBrowser(folderId ? parseInt(folderId, 10) : null, 1, { clearSearchInput: true });
                });

                el.addEventListener('dragover', (e) => {
                    if (!this.state.draggedItem || this.state.draggedItem.type !== 'files') return;
                    e.preventDefault();
                    el.classList.add('pdm-drop-target');
                });

                el.addEventListener('dragleave', () => {
                    el.classList.remove('pdm-drop-target');
                });

                el.addEventListener('drop', (e) => {
                    if (!this.state.draggedItem || this.state.draggedItem.type !== 'files') return;

                    e.preventDefault();
                    e.stopPropagation();
                    el.classList.remove('pdm-drop-target');

                    const folderId = el.dataset.folderId ? parseInt(el.dataset.folderId, 10) : null;
                    this.handleInternalFileDrop(folderId);
                });
            });

            this.renderCompactLocation();
        },

        renderContent() {
            const visibleFileIds = new Set(this.state.files.map(file => file.id));
            this.state.selectedFiles.forEach(id => {
                if (!visibleFileIds.has(id)) {
                    this.state.selectedFiles.delete(id);
                }
            });
            this.updateBulkBar();

            if (this.state.isLoading) {
                this.elements.content.innerHTML = `
                    <div class="pdm-loading">
                        <div class="pdm-spinner"></div>
                        <span>${mstvConfig.i18n.loading}</span>
                    </div>
                `;
                return;
            }

            const totalItems = this.state.folders.length + this.state.files.length;

            if (totalItems === 0) {
                if (this.state.isSearchMode) {
                    this.elements.content.innerHTML = `
                        <div class="pdm-empty-state">
                            ${PDMIcons.svg('search', 64, '', 1.5)}
                            <h3>${mstvConfig.i18n.noResults}</h3>
                            <p>${mstvConfig.i18n.searchNoResultsDesc}</p>
                        </div>
                    `;
                    return;
                }

                const actions = [];
                if (this.can('upload')) {
                    actions.push(`<button type="button" class="pdm-btn pdm-btn-primary pdm-empty-upload">
                        ${PDMIcons.svg('upload', 16, '', 2)}
                        ${mstvConfig.i18n.browseFiles}
                    </button>`);
                }
                if (this.can('manage')) {
                    actions.push(`<button type="button" class="pdm-btn pdm-btn-secondary pdm-empty-newfolder">
                        ${PDMIcons.svg('folder-plus', 16, '', 2)}
                        ${mstvConfig.i18n.untitledFolder}
                    </button>`);
                }

                this.elements.content.innerHTML = `
                    <div class="pdm-empty-state pdm-empty-state--dropzone">
                        ${PDMIcons.svg('folder-plus', 64, '', 1.5)}
                        <h3>${mstvConfig.i18n.emptyState}</h3>
                        <p>${this.can('upload') ? mstvConfig.i18n.dragDropHere : mstvConfig.i18n.emptyStateDesc}</p>
                        ${actions.length ? `<div class="pdm-empty-actions">${actions.join('')}</div>` : ''}
                    </div>
                `;
                this.elements.content.querySelector('.pdm-empty-upload')?.addEventListener('click', () => this.showUploadOverlay());
                this.elements.content.querySelector('.pdm-empty-newfolder')?.addEventListener('click', () => this.showNewFolderModal());
                return;
            }

            if (this.state.viewMode === 'grid') {
                this.renderGridView();
            } else {
                this.renderListView();
            }

            this.renderPagination();
        },

        renderGridView() {
            let html = '<div class="pdm-content-grid">';

            this.state.folders.forEach(folder => {
                const folderLabel = `${folder.name} — ${mstvConfig.i18n.folder}`;
                html += `
                    <div class="pdm-item pdm-item--folder" data-type="folder" data-id="${folder.id}" tabindex="0" role="button" aria-label="${this.escapeHtml(folderLabel)}">
                        <button type="button" class="pdm-item-open pdm-folder-open-btn" title="${this.escapeHtml(mstvConfig.i18n.open)}" aria-label="${this.escapeHtml(mstvConfig.i18n.open + ' ' + folder.name)}">
                            ${PDMIcons.svg('folder-open', 16, '', 2)}
                        </button>
                        <div class="pdm-item-icon pdm-item-icon--folder">
                            ${PDMIcons.svg('folder', 48, '', 1.5)}
                        </div>
                        <div class="pdm-item-name">${this.escapeHtml(folder.name)}${this.folderRulesBadge(folder)}</div>
                    </div>
                `;
            });

            this.state.files.forEach(files => {
                const previewUrl = this.normalizeSameOriginUrl(files.preview_url);
                const iconContent = files.exists_on_disk && files.is_image && previewUrl
                    ? `<img src="${this.escapeHtml(previewUrl)}" alt="${this.escapeHtml(files.display_name)}" loading="lazy">`
                    : this.getFileIconSvg(files.icon);
                const availabilityBadge = files.exists_on_disk
                    ? ''
                    : `<div class="pdm-item-status pdm-item-status--missing">${mstvConfig.i18n.fileMissingShort}</div>`;
                
                html += `
                    <div class="pdm-item pdm-item--files" data-type="files" data-id="${files.id}" draggable="true" tabindex="0">
                        <label class="pdm-item-select" title="${this.escapeHtml(files.display_name)}">
                            <input type="checkbox" class="pdm-file-select" value="${files.id}" aria-label="${this.escapeHtml(files.display_name)}" ${this.state.selectedFiles.has(files.id) ? 'checked' : ''}>
                        </label>
                        <div class="pdm-item-icon pdm-item-icon--${this.getFileIconClass(files.icon)}">
                            ${iconContent}
                        </div>
                        <div class="pdm-item-name">${this.escapeHtml(files.display_name)}</div>
                        ${availabilityBadge}
                        <div class="pdm-item-meta">${this.escapeHtml(files.file_size_formatted)}</div>
                    </div>
                `;
            });

            html += '</div>';
            this.elements.content.innerHTML = html;
            this.bindContentEvents();
        },

        renderListView() {
            let html = '<div class="pdm-content-list">';

            this.state.folders.forEach(folder => {
                const folderLabel = `${folder.name} — ${mstvConfig.i18n.folder}`;
                html += `
                    <div class="pdm-list-item pdm-list-item--folder" data-type="folder" data-id="${folder.id}" tabindex="0" role="button" aria-label="${this.escapeHtml(folderLabel)}">
                        <div class="pdm-list-item-icon pdm-item-icon--folder">
                            ${PDMIcons.svg('folder', 32, '', 1.5)}
                        </div>
                        <div class="pdm-list-item-info">
                            <div class="pdm-list-item-name">${this.escapeHtml(folder.name)}${this.folderRulesBadge(folder)}</div>
                            <div class="pdm-list-item-meta">${mstvConfig.i18n.folder}</div>
                        </div>
                        <button type="button" class="pdm-item-open pdm-folder-open-btn" title="${this.escapeHtml(mstvConfig.i18n.open)}" aria-label="${this.escapeHtml(mstvConfig.i18n.open + ' ' + folder.name)}">
                            ${PDMIcons.svg('folder-open', 16, '', 2)}
                        </button>
                    </div>
                `;
            });

            this.state.files.forEach(files => {
                const previewUrl = this.normalizeSameOriginUrl(files.preview_url);
                const iconContent = files.exists_on_disk && files.is_image && previewUrl
                    ? `<img src="${this.escapeHtml(previewUrl)}" alt="${this.escapeHtml(files.display_name)}" loading="lazy">`
                    : this.getFileIconSvg(files.icon, 32);
                const statusText = files.exists_on_disk ? '' : ` · ${mstvConfig.i18n.fileMissingShort}`;
                
                html += `
                    <div class="pdm-list-item pdm-list-item--files" data-type="files" data-id="${files.id}" draggable="true" tabindex="0">
                        <label class="pdm-item-select" title="${this.escapeHtml(files.display_name)}">
                            <input type="checkbox" class="pdm-file-select" value="${files.id}" aria-label="${this.escapeHtml(files.display_name)}" ${this.state.selectedFiles.has(files.id) ? 'checked' : ''}>
                        </label>
                        <div class="pdm-list-item-icon pdm-item-icon--${this.getFileIconClass(files.icon)}">
                            ${iconContent}
                        </div>
                        <div class="pdm-list-item-info">
                            <div class="pdm-list-item-name">${this.escapeHtml(files.display_name)}</div>
                            <div class="pdm-list-item-meta">${this.escapeHtml(files.file_size_formatted)} · ${this.escapeHtml(files.created_at_human)}${statusText}</div>
                        </div>
                    </div>
                `;
            });

            html += '</div>';
            this.elements.content.innerHTML = html;
            this.bindContentEvents();
        },

        renderPagination() {
            if (this.state.pagination.totalPages <= 1) {
                return;
            }

            const pager = document.createElement('div');
            const rangeLabel = this.state.isSearchMode ? mstvConfig.i18n.results : mstvConfig.i18n.files;

            pager.className = 'pdm-pagination';
            pager.innerHTML = `
                <div class="pdm-pagination-summary">
                    ${this.state.pagination.fromItem}-${this.state.pagination.toItem} ${mstvConfig.i18n.of} ${this.state.pagination.totalItems} ${rangeLabel}
                </div>
                <div class="pdm-pagination-controls">
                    <button type="button" class="pdm-btn pdm-btn-ghost pdm-pagination-btn" data-page="${this.state.pagination.page - 1}" ${this.state.pagination.hasPrev ? '' : 'disabled'}>
                        ${mstvConfig.i18n.previous}
                    </button>
                    <span class="pdm-pagination-status">
                        ${mstvConfig.i18n.page} ${this.state.pagination.page} ${mstvConfig.i18n.of} ${this.state.pagination.totalPages}
                    </span>
                    <button type="button" class="pdm-btn pdm-btn-ghost pdm-pagination-btn" data-page="${this.state.pagination.page + 1}" ${this.state.pagination.hasNext ? '' : 'disabled'}>
                        ${mstvConfig.i18n.next}
                    </button>
                </div>
            `;

            this.elements.content.appendChild(pager);
            this.bindPaginationEvents();
        },

        bindPaginationEvents() {
            this.elements.content.querySelectorAll('.pdm-pagination-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    if (btn.disabled) {
                        return;
                    }

                    const targetPage = parseInt(btn.dataset.page, 10);

                    if (Number.isNaN(targetPage) || targetPage < 1) {
                        return;
                    }

                    if (this.state.isSearchMode) {
                        this.search(this.state.searchQuery, targetPage);
                        return;
                    }

                    this.loadBrowser(this.state.currentFolder, targetPage);
                });
            });
        },

        bindContentEvents() {
            this.elements.content.querySelectorAll('.pdm-item, .pdm-list-item').forEach(el => {
                const selectItem = () => {
                    const type = el.dataset.type;
                    const id = parseInt(el.dataset.id);

                    if (type === 'folder') {
                        this.selectFolder(id);
                    } else {
                        this.selectFile(id);
                    }
                };

                el.addEventListener('click', (e) => {
                    if (e.target.closest('.pdm-item-actions') || e.target.closest('.pdm-list-item-actions') || e.target.closest('.pdm-folder-open-btn')) return;
                    selectItem();
                });

                el.addEventListener('keydown', (e) => {
                    if (e.target.closest('input, button')) return;
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        selectItem();
                    }
                });

                if (el.dataset.type === 'folder') {
                    el.addEventListener('dblclick', () => {
                        const id = parseInt(el.dataset.id);
                        this.openFolder(id);
                    });
                } else {
                    el.addEventListener('dblclick', (e) => {
                        if (e.target.closest('input, .pdm-item-actions, .pdm-list-item-actions')) {
                            return;
                        }

                        this.previewFile(parseInt(el.dataset.id));
                    });
                }

                el.addEventListener('contextmenu', (e) => {
                    e.preventDefault();
                    const type = el.dataset.type;
                    const id = parseInt(el.dataset.id);
                    
                    if (type === 'folder') {
                        this.showFolderContextMenu(e, id);
                    } else {
                        this.showFileContextMenu(e, id);
                    }
                });

                el.addEventListener('dragstart', (e) => {
                    if (el.dataset.type !== 'files') {
                        e.preventDefault();
                        return;
                    }

                    e.dataTransfer.setData('text/plain', JSON.stringify({
                        type: el.dataset.type,
                        id: parseInt(el.dataset.id)
                    }));
                    e.dataTransfer.effectAllowed = 'move';
                    this.state.draggedItem = {
                        type: el.dataset.type,
                        id: parseInt(el.dataset.id, 10)
                    };
                    el.classList.add('pdm-dragging');
                });

                el.addEventListener('dragend', () => {
                    el.classList.remove('pdm-dragging');
                    this.state.draggedItem = null;
                    this.clearDropTargets();
                });

                if (el.dataset.type === 'folder') {
                    el.addEventListener('dragover', (e) => {
                        e.preventDefault();
                        el.classList.add('pdm-drop-target');
                    });

                    el.addEventListener('dragleave', () => {
                        el.classList.remove('pdm-drop-target');
                    });

                    el.addEventListener('drop', (e) => {
                        e.preventDefault();
                        el.classList.remove('pdm-drop-target');
                        
                        try {
                            const data = JSON.parse(e.dataTransfer.getData('text/plain'));
                            if (data.type === 'files') {
                                this.moveFile(data.id, parseInt(el.dataset.id, 10));
                            }
                        } catch (err) {
                            console.error('Drop error:', err);
                        } finally {
                            this.state.draggedItem = null;
                            this.clearDropTargets();
                        }
                    });
                }
            });

            this.elements.content.querySelectorAll('.pdm-action-rename').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const el = e.target.closest('[data-type]');
                    const type = el.dataset.type;
                    const id = parseInt(el.dataset.id);
                    if (type === 'folder') {
                        this.showRenameFolderModal(id);
                    } else {
                        this.showRenameFileModal(id);
                    }
                });
            });

            this.elements.content.querySelectorAll('.pdm-action-delete').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const el = e.target.closest('[data-type]');
                    const type = el.dataset.type;
                    const id = parseInt(el.dataset.id);
                    if (type === 'folder') {
                        this.deleteFolder(id);
                    } else {
                        this.deleteFile(id);
                    }
                });
            });

            this.elements.content.querySelectorAll('.pdm-action-download').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const el = e.target.closest('[data-type="files"]');
                    const id = parseInt(el.dataset.id);
                    this.downloadFile(id);
                });
            });

            this.elements.content.querySelectorAll('.pdm-action-preview').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const el = e.target.closest('[data-type="files"]');
                    const id = parseInt(el.dataset.id);
                    this.previewFile(id);
                });
            });

            this.elements.content.querySelectorAll('.pdm-action-move').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const el = e.target.closest('[data-type="files"]');
                    const id = parseInt(el.dataset.id);
                    this.showMoveFileModal(id);
                });
            });

            this.elements.content.querySelectorAll('.pdm-folder-open-btn').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const el = btn.closest('[data-type="folder"]');
                    const id = parseInt(el?.dataset.id, 10);
                    if (id) {
                        this.openFolder(id);
                    }
                });
            });

            this.elements.content.querySelectorAll('.pdm-file-select').forEach(checkbox => {
                checkbox.addEventListener('click', (e) => e.stopPropagation());
                checkbox.addEventListener('change', () => {
                    const id = parseInt(checkbox.value, 10);
                    const item = checkbox.closest('.pdm-item, .pdm-list-item');

                    if (checkbox.checked) {
                        this.state.selectedFiles.add(id);
                        item?.classList.add('pdm-item--selected');
                    } else {
                        this.state.selectedFiles.delete(id);
                        item?.classList.remove('pdm-item--selected');
                    }

                    this.updateBulkBar();
                });
            });
        },

        updateBulkBar() {
            const count = this.state.selectedFiles.size;

            if (!this.elements.bulkBar) {
                return;
            }

            this.elements.bulkBar.classList.toggle('pdm-hidden', count === 0);

            if (this.elements.bulkCount) {
                this.elements.bulkCount.textContent = `${count} ${mstvConfig.i18n.selected}`;
            }
        },

        clearSelection() {
            this.state.selectedFiles.clear();
            this.elements.content?.querySelectorAll('.pdm-file-select').forEach((checkbox) => {
                checkbox.checked = false;
                checkbox.closest('.pdm-item, .pdm-list-item')?.classList.remove('pdm-item--selected');
            });
            this.updateBulkBar();
        },

        selectedFileIds() {
            return Array.from(this.state.selectedFiles);
        },

        async bulkDeleteFiles() {
            const ids = this.selectedFileIds();

            if (ids.length === 0) {
                return;
            }

            const confirmed = await this.confirmDialog(mstvConfig.i18n.confirmDelete, {
                danger: true,
                confirmLabel: mstvConfig.i18n.delete,
            });

            if (!confirmed) {
                return;
            }

            try {
                const response = await this.apiPost('files/bulk', { action: 'delete', ids });
                const failed = Number(response.failed || 0);

                this.state.selectedFiles.clear();
                this.updateBulkBar();
                this.showToast(
                    failed > 0
                        ? `${Number(response.succeeded || 0)}/${ids.length} ${mstvConfig.i18n.files}`
                        : mstvConfig.i18n.deleteSuccess,
                    failed > 0 ? 'error' : 'success'
                );
                await this.loadBrowser(this.state.currentFolder ?? null, this.state.pagination.page);
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'deleteError'), 'error');
            }
        },

        bulkMoveFiles() {
            const ids = this.selectedFileIds();

            if (ids.length === 0) {
                return;
            }

            const html = `
                <div class="pdm-field">
                    <label class="pdm-field-label">${mstvConfig.i18n.moveTo}</label>
                    <div class="pdm-move-tree">
                        <div class="pdm-move-item" data-folder-id="">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                            </svg>
                            <span>${mstvConfig.i18n.rootFolder}</span>
                        </div>
                        ${this.buildMoveTreeHtml(this.state.folderTree, null, 0)}
                    </div>
                </div>
            `;

            const footer = `
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                <button type="button" class="pdm-btn pdm-btn-primary pdm-modal-confirm" disabled>${mstvConfig.i18n.confirm}</button>
            `;

            this.showModal(mstvConfig.i18n.move, html, footer);

            let selectedFolderId = null;

            this.elements.modal.querySelectorAll('.pdm-move-item').forEach(el => {
                el.addEventListener('click', () => {
                    this.elements.modal.querySelectorAll('.pdm-move-item').forEach(item => {
                        item.classList.remove('active');
                    });
                    el.classList.add('active');

                    selectedFolderId = el.dataset.folderId ? parseInt(el.dataset.folderId, 10) : null;
                    this.elements.modal.querySelector('.pdm-modal-confirm')?.removeAttribute('disabled');
                });
            });

            this.elements.modal.querySelector('.pdm-modal-cancel')?.addEventListener('click', () => this.hideModal());

            this.bindModalConfirm(async () => {
                try {
                    const response = await this.apiPost('files/bulk', {
                        action: 'move',
                        ids,
                        target_folder_id: selectedFolderId,
                    });
                    const failed = Number(response.failed || 0);

                    this.state.selectedFiles.clear();
                    this.updateBulkBar();
                    this.showToast(
                        failed > 0
                            ? `${Number(response.succeeded || 0)}/${ids.length} ${mstvConfig.i18n.files}`
                            : mstvConfig.i18n.moveSuccess,
                        failed > 0 ? 'error' : 'success'
                    );
                    await this.loadBrowser(this.state.currentFolder ?? null, this.state.pagination.page);
                } catch (error) {
                    this.showToast(this.apiErrorMessage(error, 'moveError'), 'error');
                }
            });
        },

        bulkDownloadFiles() {
            const ids = this.selectedFileIds();

            if (ids.length === 0) {
                return;
            }

            this.startExport({ mode: 'files', fileIds: ids });
        },

        async showVersionsModal(fileId) {
            try {
                const response = await this.apiGet(`files/${fileId}/versions`);
                const versions = Array.isArray(response.items) ? response.items : [];
                const rows = versions.length
                    ? versions.map(version => `
                        <div class="pdm-version-row" data-version-id="${version.id}">
                            <span class="pdm-version-number">v${version.version_no}</span>
                            <span class="pdm-version-meta">${this.formatBytes(Number(version.file_size || 0))} · ${this.escapeHtml(String(version.created_at || ''))}</span>
                            <button type="button" class="pdm-btn pdm-btn-secondary pdm-btn-sm pdm-version-restore" data-version-id="${version.id}">
                                ${mstvConfig.i18n.versionRestore}
                            </button>
                        </div>
                    `).join('')
                    : `<p class="pdm-perm-empty">${mstvConfig.i18n.versionNone}</p>`;

                const html = `
                    <div class="pdm-field">
                        <div class="pdm-version-list">${rows}</div>
                    </div>
                    <div class="pdm-field">
                        <label class="pdm-field-label" for="pdm-version-file">${mstvConfig.i18n.versionUpload}</label>
                        <input type="file" id="pdm-version-file" class="pdm-file-field">
                    </div>
                `;
                const footer = `
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                    <button type="button" class="pdm-btn pdm-btn-primary pdm-modal-confirm">${mstvConfig.i18n.versionUpload}</button>
                `;

                this.showModal(mstvConfig.i18n.versionHistory, html, footer);
                this.elements.modal.querySelector('.pdm-modal-cancel')?.addEventListener('click', () => this.hideModal());

                this.elements.modal.querySelectorAll('.pdm-version-restore').forEach(button => {
                    button.addEventListener('click', async () => {
                        const versionId = parseInt(button.dataset.versionId, 10);

                        if (!versionId) {
                            return;
                        }

                        const confirmed = await this.confirmDialog(mstvConfig.i18n.versionRestoreConfirm, {
                            danger: true,
                            confirmLabel: mstvConfig.i18n.versionRestore,
                        });

                        if (!confirmed) {
                            return;
                        }

                        button.disabled = true;

                        try {
                            await this.apiPost(`versions/${versionId}/restore`, {});
                            this.showToast(mstvConfig.i18n.versionRestored, 'success');
                            this.hideModal();
                            await this.loadBrowser(this.state.currentFolder ?? null, this.state.pagination.page);
                        } catch (error) {
                            this.showToast(this.apiErrorMessage(error, 'versionError'), 'error');
                            button.disabled = false;
                        }
                    });
                });

                this.bindModalConfirm(async () => {
                    const input = this.elements.modal.querySelector('#pdm-version-file');
                    const file = input && input.files ? input.files[0] : null;

                    if (!file) {
                        return;
                    }

                    const body = new FormData();
                    body.append('file', file);

                    try {
                        const upload = await fetch(this.buildApiUrl(`files/${fileId}/versions`), {
                            method: 'POST',
                            headers: { 'X-WP-Nonce': mstvConfig.restNonce },
                            body,
                        });
                        const data = await upload.json().catch(() => ({}));

                        if (!upload.ok) {
                            throw new Error(data && data.message ? String(data.message) : 'version error');
                        }

                        this.showToast(mstvConfig.i18n.versionSaved, 'success');
                        this.hideModal();
                        await this.loadBrowser(this.state.currentFolder ?? null, this.state.pagination.page);
                    } catch (error) {
                        this.showToast(mstvConfig.i18n.versionError, 'error');
                    }
                });
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'versionError'), 'error');
            }
        },

        shareFile(fileId) {
            const files = this.state.files.find(f => f.id === fileId);

            if (!files) {
                return;
            }

            const option = (value, label) => `<option value="${value}">${label}</option>`;
            const html = `
                <div class="pdm-field">
                    <label class="pdm-field-label" for="pdm-share-expiry">${mstvConfig.i18n.shareExpiration}</label>
                    <select class="pdm-select" id="pdm-share-expiry">
                        ${option(0, mstvConfig.i18n.shareNever)}
                        ${option(1, mstvConfig.i18n.shareHour)}
                        ${option(24, mstvConfig.i18n.shareDay)}
                        ${option(168, mstvConfig.i18n.shareWeek)}
                        ${option(720, mstvConfig.i18n.shareMonth)}
                    </select>
                </div>
                <div class="pdm-field">
                    <label class="pdm-field-label" for="pdm-share-password">${mstvConfig.i18n.sharePassword}</label>
                    <input type="password" class="pdm-input" id="pdm-share-password" autocomplete="new-password">
                </div>
                <div class="pdm-field">
                    <label class="pdm-field-label" for="pdm-share-max">${mstvConfig.i18n.shareMaxDownloads}</label>
                    <input type="number" class="pdm-input" id="pdm-share-max" min="1" step="1">
                </div>
                <div class="pdm-field pdm-hidden" id="pdm-share-result">
                    <label class="pdm-field-label" for="pdm-share-url">${mstvConfig.i18n.shareCopy}</label>
                    <input type="text" class="pdm-input" id="pdm-share-url" readonly>
                </div>
            `;
            const footer = `
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                <button type="button" class="pdm-btn pdm-btn-primary pdm-modal-confirm">${mstvConfig.i18n.shareCreate}</button>
            `;

            this.showModal(mstvConfig.i18n.share, html, footer);
            this.elements.modal.querySelector('.pdm-modal-cancel')?.addEventListener('click', () => this.hideModal());

            let created = false;
            let createdUrl = '';

            this.bindModalConfirm(async () => {
                const confirm = this.elements.modal.querySelector('.pdm-modal-confirm');

                if (created) {
                    if (createdUrl && navigator.clipboard) {
                        try {
                            await navigator.clipboard.writeText(createdUrl);
                        } catch (error) {
                            // Clipboard access can be denied; the URL stays selectable.
                        }
                    }

                    this.showToast(mstvConfig.i18n.shareCopied, 'success');
                    return;
                }

                const expiry = parseInt(this.elements.modal.querySelector('#pdm-share-expiry')?.value || '0', 10) || 0;
                const password = this.elements.modal.querySelector('#pdm-share-password')?.value || '';
                const maxValue = parseInt(this.elements.modal.querySelector('#pdm-share-max')?.value || '', 10);

                try {
                    const response = await this.apiPost(`files/${fileId}/share`, {
                        expires_in: expiry,
                        password,
                        max_downloads: Number.isFinite(maxValue) && maxValue > 0 ? maxValue : null,
                    });

                    const urlInput = this.elements.modal.querySelector('#pdm-share-url');
                    const result = this.elements.modal.querySelector('#pdm-share-result');

                    created = true;
                    createdUrl = String(response.url || '');

                    if (urlInput) {
                        urlInput.value = createdUrl;
                    }

                    result?.classList.remove('pdm-hidden');

                    ['#pdm-share-expiry', '#pdm-share-password', '#pdm-share-max'].forEach(selector => {
                        this.elements.modal.querySelector(selector)?.closest('.pdm-field')?.classList.add('pdm-hidden');
                    });

                    if (confirm) {
                        confirm.disabled = false;
                        confirm.textContent = mstvConfig.i18n.shareCopyLink;
                    }

                    const cancel = this.elements.modal.querySelector('.pdm-modal-cancel');

                    if (cancel) {
                        cancel.textContent = mstvConfig.i18n.close;
                    }

                    urlInput?.select();

                    if (navigator.clipboard && createdUrl) {
                        navigator.clipboard.writeText(createdUrl).catch(() => {});
                    }

                    this.showToast(mstvConfig.i18n.shareCreated, 'success');
                } catch (error) {
                    this.showToast(this.apiErrorMessage(error, 'shareError'), 'error');
                }
            });
        },

        selectFile(fileId) {
            const files = this.state.files.find(f => f.id === fileId);
            if (!files) return;

            this.state.selectedFile = files;
            this.state.selectedFolder = null;

            this.elements.content.querySelectorAll('.pdm-item, .pdm-list-item').forEach(el => {
                el.classList.remove('selected');
            });

            const selectedEl = this.elements.content.querySelector(`[data-type="files"][data-id="${fileId}"]`);
            if (selectedEl) {
                selectedEl.classList.add('selected');
            }

            this.renderFileDetails(files);
        },

        selectFolder(folderId) {
            const folder = this.state.folders.find(f => f.id === folderId);
            if (!folder) return;

            this.state.selectedFolder = folder;
            this.state.selectedFile = null;

            this.elements.content.querySelectorAll('.pdm-item, .pdm-list-item').forEach(el => {
                el.classList.remove('selected');
            });

            const selectedEl = this.elements.content.querySelector(`[data-type="folder"][data-id="${folderId}"]`);
            if (selectedEl) {
                selectedEl.classList.add('selected');
            }

            this.renderFolderDetails(folder);
        },

        openFolder(folderId) {
            this.state.selectedFolder = null;
            this.state.selectedFile = null;
            this.loadBrowser(folderId, 1, { clearSearchInput: true });
        },

        renderFileDetails(files) {
            const isAvailable = this.isFileAvailable(files);
            const previewUrl = this.normalizeSameOriginUrl(files.preview_url);
            const hasImagePreview = isAvailable && files.is_previewable && files.icon === 'image' && previewUrl;
            this.elements.details.classList.remove('pdm-details--empty');
            const html = `
                <div class="pdm-details-header">
                    <div class="pdm-details-header-top">
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-details-close" aria-label="${this.escapeHtml(mstvConfig.i18n.close)}">
                            ${PDMIcons.svg('x', 18, '', 2)}
                        </button>
                    </div>
                    <div class="pdm-details-preview pdm-details-preview--${this.getFileIconClass(files.icon)} ${hasImagePreview ? '' : 'pdm-details-preview--compact'}">
                        ${hasImagePreview
                            ? `<img src="${this.escapeHtml(previewUrl)}" alt="${this.escapeHtml(files.display_name)}">`
                            : this.getFileIconSvg(files.icon, 64)
                        }
                    </div>
                    <div class="pdm-details-name">${this.escapeHtml(files.display_name)}</div>
                </div>
                <div class="pdm-details-body">
                    ${isAvailable ? '' : `
                        <div class="pdm-details-notice pdm-details-notice--warning">
                            <strong>${mstvConfig.i18n.fileMissing}</strong>
                            <span>${mstvConfig.i18n.fileMissingDesc}</span>
                        </div>
                    `}
                    <div class="pdm-details-section">
                        <div class="pdm-details-section-title">${mstvConfig.i18n.file}</div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.name}</span>
                            <span class="pdm-details-row-value">${this.escapeHtml(files.display_name)}</span>
                        </div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.type}</span>
                            <span class="pdm-details-row-value">.${this.escapeHtml(String(files.extension || '').toUpperCase())}</span>
                        </div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.size}</span>
                            <span class="pdm-details-row-value">${this.escapeHtml(files.file_size_formatted)}</span>
                        </div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.created}</span>
                            <span class="pdm-details-row-value">${this.escapeHtml(files.created_at_human)}</span>
                        </div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.availability}</span>
                            <span class="pdm-details-row-value ${isAvailable ? '' : 'pdm-details-row-value--danger'}">${isAvailable ? mstvConfig.i18n.available : mstvConfig.i18n.missing}</span>
                        </div>
                    </div>
                </div>
                <div class="pdm-details-actions">
                    ${files.is_previewable ? `
                        <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-preview-btn" ${isAvailable ? '' : 'disabled'}>
                            ${PDMIcons.svg('eye', 16, '', 2)}
                            ${mstvConfig.i18n.preview}
                        </button>
                    ` : ''}
                    ${this.can('download') ? `
                    <button type="button" class="pdm-btn pdm-btn-primary pdm-details-download-btn" ${isAvailable ? '' : 'disabled'}>
                        ${PDMIcons.svg('download', 16, '', 2)}
                        ${mstvConfig.i18n.download}
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-share-btn" ${isAvailable ? '' : 'disabled'}>
                        ${PDMIcons.svg('share-2', 16, '', 2)}
                        ${mstvConfig.i18n.share}
                    </button>
                    ` : ''}
                    ${this.can('manage') ? `
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-versions-btn">
                        ${PDMIcons.svg('history', 16, '', 2)}
                        ${mstvConfig.i18n.versionHistory}
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-rename-btn">
                        ${PDMIcons.svg('pencil', 16, '', 2)}
                        ${mstvConfig.i18n.rename}
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-move-btn">
                        ${PDMIcons.svg('folder-input', 16, '', 2)}
                        ${mstvConfig.i18n.move}
                    </button>
                    ` : ''}
                    ${this.can('delete') ? `
                    <button type="button" class="pdm-btn pdm-btn-danger pdm-details-delete-btn">
                        ${PDMIcons.svg('trash-2', 16, '', 2)}
                        ${mstvConfig.i18n.delete}
                    </button>
                    ` : ''}
                </div>
            `;

            this.elements.details.innerHTML = html;

            this.elements.details.querySelector('.pdm-details-preview-btn')?.addEventListener('click', () => {
                this.previewFile(files.id);
            });

            this.elements.details.querySelector('.pdm-details-download-btn')?.addEventListener('click', () => {
                this.downloadFile(files.id);
            });

            this.elements.details.querySelector('.pdm-details-share-btn')?.addEventListener('click', () => {
                this.shareFile(files.id);
            });

            this.elements.details.querySelector('.pdm-details-rename-btn')?.addEventListener('click', () => {
                this.showRenameFileModal(files.id);
            });

            this.elements.details.querySelector('.pdm-details-versions-btn')?.addEventListener('click', () => {
                this.showVersionsModal(files.id);
            });

            this.elements.details.querySelector('.pdm-details-move-btn')?.addEventListener('click', () => {
                this.showMoveFileModal(files.id);
            });

            this.elements.details.querySelector('.pdm-details-delete-btn')?.addEventListener('click', () => {
                this.deleteFile(files.id);
            });

            this.elements.details.querySelector('.pdm-details-close')?.addEventListener('click', () => {
                this.dismissDetails();
            });

            this.openMobileDetails();
        },

        renderFolderDetails(folder) {
            this.elements.details.classList.remove('pdm-details--empty');
            const html = `
                <div class="pdm-details-header">
                    <div class="pdm-details-header-top">
                        <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-details-close" aria-label="${this.escapeHtml(mstvConfig.i18n.close)}">
                            ${PDMIcons.svg('x', 18, '', 2)}
                        </button>
                    </div>
                    <div class="pdm-details-preview pdm-details-preview--folder pdm-details-preview--compact">
                        ${this.getFileIconSvg('folder', 64)}
                    </div>
                    <div class="pdm-details-name">${this.escapeHtml(folder.name)}</div>
                </div>
                <div class="pdm-details-body">
                    <div class="pdm-details-section">
                        <div class="pdm-details-section-title">${mstvConfig.i18n.folder}</div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.name}</span>
                            <span class="pdm-details-row-value">${this.escapeHtml(folder.name)}</span>
                        </div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.type}</span>
                            <span class="pdm-details-row-value">${mstvConfig.i18n.folder}</span>
                        </div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.created}</span>
                            <span class="pdm-details-row-value">${this.escapeHtml(folder.created_at_human)}</span>
                        </div>
                        <div class="pdm-details-row">
                            <span class="pdm-details-row-label">${mstvConfig.i18n.status}</span>
                            <span class="pdm-details-row-value">${folder.has_children ? mstvConfig.i18n.folderHasChildren : mstvConfig.i18n.folderEmpty}</span>
                        </div>
                    </div>
                </div>
                <div class="pdm-details-actions">
                    <button type="button" class="pdm-btn pdm-btn-primary pdm-details-open-folder-btn">
                        ${PDMIcons.svg('folder-open', 16, '', 2)}
                        ${mstvConfig.i18n.open}
                    </button>
                    ${this.folderCanManageRules(folder) ? `
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-permissions-folder-btn">
                        ${PDMIcons.svg('shield-check', 16, '', 2)}
                        ${mstvConfig.i18n.permissions}
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-rename-folder-btn">
                        ${PDMIcons.svg('pencil', 16, '', 2)}
                        ${mstvConfig.i18n.rename}
                    </button>
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-details-move-folder-btn">
                        ${PDMIcons.svg('folder-input', 16, '', 2)}
                        ${mstvConfig.i18n.move}
                    </button>
                    ` : ''}
                    ${this.folderCan(folder, 'delete') ? `
                    <button type="button" class="pdm-btn pdm-btn-danger pdm-details-delete-folder-btn">
                        ${PDMIcons.svg('trash-2', 16, '', 2)}
                        ${mstvConfig.i18n.delete}
                    </button>
                    ` : ''}
                </div>
            `;

            this.elements.details.innerHTML = html;

            this.elements.details.querySelector('.pdm-details-open-folder-btn')?.addEventListener('click', () => {
                this.openFolder(folder.id);
            });

            this.elements.details.querySelector('.pdm-details-permissions-folder-btn')?.addEventListener('click', () => {
                this.openFolderPermissions(folder.id, folder.name);
            });

            this.elements.details.querySelector('.pdm-details-rename-folder-btn')?.addEventListener('click', () => {
                this.showRenameFolderModal(folder.id);
            });

            this.elements.details.querySelector('.pdm-details-move-folder-btn')?.addEventListener('click', () => {
                this.showMoveFolderModal(folder.id);
            });

            this.elements.details.querySelector('.pdm-details-delete-folder-btn')?.addEventListener('click', () => {
                this.deleteFolder(folder.id);
            });

            this.elements.details.querySelector('.pdm-details-close')?.addEventListener('click', () => {
                this.dismissDetails();
            });

            this.openMobileDetails();
        },

        bindModalConfirm(handler) {
            const button = this.elements.modal?.querySelector('.pdm-modal-confirm');
            if (!button) return;

            let inFlight = false;
            button.addEventListener('click', async () => {
                if (inFlight || button.disabled) return;
                inFlight = true;
                button.disabled = true;
                try {
                    await handler();
                } finally {
                    inFlight = false;
                    if (button.isConnected && this.elements.modal?.classList.contains('active')) {
                        button.disabled = false;
                    }
                }
            });
        },

        /**
         * Shared debounced user-search widget.
         *
         * Renders one result element per user through `render(user)` (the markup
         * must carry data-pdm-user-id and, when the pick needs the display name,
         * data-pdm-user-label), drops stale responses via a global sequence
         * counter, and calls `onPick(id, label, option, ctx)` on a result click.
         * `onShown(shown)` reports whether a result list (possibly the empty
         * state) is currently rendered.
         */
        bindUserSearch({ input, results, render, renderEmpty = null, onPick, onShown = null }) {
            if (!input || !results || typeof render !== 'function' || typeof onPick !== 'function') {
                return;
            }

            const runSearch = this.debounce(async () => {
                const query = input.value.trim();

                if (query.length < 2) {
                    results.innerHTML = '';
                    if (onShown) {
                        onShown(false);
                    }
                    return;
                }

                this._userSearchSeq = (this._userSearchSeq || 0) + 1;
                const seq = this._userSearchSeq;

                try {
                    const res = await this.apiGet(`users/search?q=${encodeURIComponent(query)}`);
                    if (seq !== this._userSearchSeq) return;

                    const users = res.data || [];
                    results.innerHTML = users.length > 0
                        ? users.map(user => render(user)).join('')
                        : (renderEmpty ? renderEmpty() : '');
                    if (onShown) {
                        onShown(true);
                    }

                    results.querySelectorAll('[data-pdm-user-id]').forEach(option => {
                        option.addEventListener('click', () => {
                            onPick(
                                parseInt(option.dataset.pdmUserId, 10),
                                option.dataset.pdmUserLabel || '',
                                option,
                                { input, results }
                            );
                        });
                    });
                } catch (e) { /* ignore search errors */ }
            }, 300);

            input.addEventListener('input', runSearch);
        },

        /**
         * Shared single-line text prompt modal (create folder, rename folder,
         * rename file). The confirm handler runs through the double-submit
         * guard and only fires for a non-empty trimmed value.
         */
        showTextPromptModal({ title, initial = '', onConfirm }) {
            const html = `
                <div class="pdm-field">
                    <label class="pdm-field-label">${mstvConfig.i18n.name}</label>
                    <input type="text" class="pdm-input" id="pdm-text-prompt-input" value="${this.escapeHtml(initial)}" autofocus>
                </div>
            `;

            const footer = `
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                <button type="button" class="pdm-btn pdm-btn-primary pdm-modal-confirm">${mstvConfig.i18n.confirm}</button>
            `;

            this.showModal(title, html, footer);

            const input = document.getElementById('pdm-text-prompt-input');
            input?.select();

            this.elements.modal.querySelector('.pdm-modal-cancel')?.addEventListener('click', () => this.hideModal());
            this.bindModalConfirm(async () => {
                const value = input?.value?.trim();
                if (value) {
                    await onConfirm(value);
                }
            });
        },

        showNewFolderModal() {
            this.showTextPromptModal({
                title: mstvConfig.i18n.newFolder,
                initial: mstvConfig.i18n.untitledFolder,
                onConfirm: name => this.createFolder(name)
            });
        },

        showRenameFolderModal(folderId) {
            const folder = this.state.folders.find(f => f.id === folderId);
            if (!folder) return;

            this.showTextPromptModal({
                title: mstvConfig.i18n.rename,
                initial: folder.name,
                onConfirm: name => this.renameFolder(folderId, name)
            });
        },

        showRenameFileModal(fileId) {
            const files = this.state.files.find(f => f.id === fileId);
            if (!files) return;

            const fallbackName = files.original_name
                ? files.original_name.replace(/\.[^/.]+$/, '')
                : '';

            this.showTextPromptModal({
                title: mstvConfig.i18n.rename,
                initial: (files.display_name || fallbackName || '').trim(),
                onConfirm: name => this.renameFile(fileId, name)
            });
        },

        showMoveFileModal(fileId) {
            const files = this.state.files.find(f => f.id === fileId);
            if (!files) return;

            const folderTreeHtml = this.buildMoveTreeHtml(this.state.folderTree, files.folder_id);

            const html = `
                <div class="pdm-field">
                    <label class="pdm-field-label">${mstvConfig.i18n.moveTo}</label>
                    <div class="pdm-move-tree">
                        <div class="pdm-move-item ${files.folder_id === null ? 'current' : ''}" data-folder-id="">
                            ${PDMIcons.svg('house', 18, '', 2)}
                            <span>${mstvConfig.i18n.rootFolder}</span>
                        </div>
                        ${folderTreeHtml}
                    </div>
                </div>
            `;

            const footer = `
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                <button type="button" class="pdm-btn pdm-btn-primary pdm-modal-confirm" disabled>${mstvConfig.i18n.confirm}</button>
            `;

            this.showModal(mstvConfig.i18n.move, html, footer);

            let selectedFolderId = null;

            this.elements.modal.querySelectorAll('.pdm-move-item').forEach(el => {
                el.addEventListener('click', () => {
                    if (el.classList.contains('current')) return;
                    
                    this.elements.modal.querySelectorAll('.pdm-move-item').forEach(item => {
                        item.classList.remove('active');
                    });
                    el.classList.add('active');
                    
                    selectedFolderId = el.dataset.folderId ? parseInt(el.dataset.folderId) : null;
                    this.elements.modal.querySelector('.pdm-modal-confirm')?.removeAttribute('disabled');
                });
            });

            this.elements.modal.querySelector('.pdm-modal-cancel')?.addEventListener('click', () => this.hideModal());
            this.bindModalConfirm(async () => {
                await this.moveFile(fileId, selectedFolderId);
            });
        },

        showMoveFolderModal(folderId) {
            const folder = this.state.folders.find(f => f.id === folderId);
            if (!folder) return;

            const currentParentId = folder.parent_id ?? null;
            // Exclude the folder itself and its subtree from the destinations to prevent cycles.
            const folderTreeHtml = this.buildMoveTreeHtml(this.state.folderTree, currentParentId, 0, folderId);

            const html = `
                <div class="pdm-field">
                    <label class="pdm-field-label">${mstvConfig.i18n.moveTo}</label>
                    <div class="pdm-move-tree">
                        <div class="pdm-move-item ${currentParentId === null ? 'current' : ''}" data-folder-id="">
                            ${PDMIcons.svg('house', 18, '', 2)}
                            <span>${mstvConfig.i18n.rootFolder}</span>
                        </div>
                        ${folderTreeHtml}
                    </div>
                </div>
            `;

            const footer = `
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                <button type="button" class="pdm-btn pdm-btn-primary pdm-modal-confirm" disabled>${mstvConfig.i18n.confirm}</button>
            `;

            this.showModal(mstvConfig.i18n.move, html, footer);

            let selectedParentId = null;

            this.elements.modal.querySelectorAll('.pdm-move-item').forEach(el => {
                el.addEventListener('click', () => {
                    if (el.classList.contains('current')) return;

                    this.elements.modal.querySelectorAll('.pdm-move-item').forEach(item => {
                        item.classList.remove('active');
                    });
                    el.classList.add('active');

                    selectedParentId = el.dataset.folderId ? parseInt(el.dataset.folderId) : null;
                    this.elements.modal.querySelector('.pdm-modal-confirm')?.removeAttribute('disabled');
                });
            });

            this.elements.modal.querySelector('.pdm-modal-cancel')?.addEventListener('click', () => this.hideModal());
            this.bindModalConfirm(async () => {
                await this.moveFolder(folderId, selectedParentId);
            });
        },

        buildMoveTreeHtml(folders, currentFolderId, level = 0, excludeFolderId = null) {
            if (!folders || folders.length === 0) return '';

            return folders.map(folder => {
                if (excludeFolderId !== null && folder.id === excludeFolderId) {
                    return '';
                }

                const isCurrent = folder.id === currentFolderId;
                let html = `
                    <div class="pdm-move-item ${isCurrent ? 'current' : ''}" data-folder-id="${folder.id}" style="padding-left: ${12 + level * 20}px;">
                        ${PDMIcons.svg('folder', 18, '', 2)}
                        <span>${this.escapeHtml(folder.name)}</span>
                    </div>
                `;

                if (folder.children && folder.children.length > 0) {
                    html += this.buildMoveTreeHtml(folder.children, currentFolderId, level + 1, excludeFolderId);
                }

                return html;
            }).join('');
        },

        async createFolder(name) {
            try {
                const payload = { name };

                if (this.state.currentFolder !== null) {
                    payload.parent_id = this.state.currentFolder;
                }

                const response = await this.apiPost('folders', payload);

                if (response.success) {
                    this.showToast(mstvConfig.i18n.folderCreateSuccess, 'success');
                    this.hideModal();
                    await this.loadBrowser(this.state.currentFolder, 1, { clearSearchInput: true });
                } else {
                    this.showToast(response.message || mstvConfig.i18n.folderCreateError, 'error');
                }
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'folderCreateError'), 'error');
                console.error('Create folder error:', error);
            }
        },

        async renameFolder(folderId, name) {
            try {
                const response = await this.apiPatch(`folders/${folderId}`, { name });

                if (response.success) {
                    this.showToast(mstvConfig.i18n.renameSuccess, 'success');
                    this.hideModal();
                    await this.loadBrowser(this.state.currentFolder, 1, { clearSearchInput: true });
                } else {
                    this.showToast(response.message || mstvConfig.i18n.renameError, 'error');
                }
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'renameError'), 'error');
                console.error('Rename folder error:', error);
            }
        },

        async deleteFolder(folderId) {
            const confirmed = await this.confirmDialog(mstvConfig.i18n.confirmDeleteFolder, {
                danger: true,
                confirmLabel: mstvConfig.i18n.delete,
            });
            if (!confirmed) return;

            try {
                const response = await this.apiDelete(`folders/${folderId}`);

                if (response.success) {
                    this.showToast(mstvConfig.i18n.deleteSuccess, 'success');
                    await this.loadBrowser(this.state.currentFolder, 1, { clearSearchInput: true });
                } else {
                    this.showToast(response.message || mstvConfig.i18n.deleteError, 'error');
                }
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'deleteError'), 'error');
                console.error('Delete folder error:', error);
            }
        },

        async renameFile(fileId, name) {
            try {
                const response = await this.apiPatch(`files/${fileId}`, { display_name: name });

                if (response.success) {
                    this.showToast(mstvConfig.i18n.renameSuccess, 'success');
                    this.hideModal();
                    await this.reloadCurrentView();
                } else {
                    this.showToast(response.message || mstvConfig.i18n.renameError, 'error');
                }
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'renameError'), 'error');
                console.error('Rename files error:', error);
            }
        },

        async deleteFile(fileId) {
            const confirmed = await this.confirmDialog(mstvConfig.i18n.confirmDelete, {
                danger: true,
                confirmLabel: mstvConfig.i18n.delete,
            });
            if (!confirmed) return;

            try {
                const response = await this.apiDelete(`files/${fileId}`);

                if (response.success) {
                    this.showToast(mstvConfig.i18n.deleteSuccess, 'success');
                    await this.reloadCurrentView();
                    this.clearDetails();
                } else {
                    this.showToast(response.message || mstvConfig.i18n.deleteError, 'error');
                }
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'deleteError'), 'error');
                console.error('Delete files error:', error);
            }
        },

        async moveFile(fileId, targetFolderId) {
            try {
                const payload = {};

                if (targetFolderId !== null) {
                    payload.folder_id = targetFolderId;
                }

                const response = await this.apiPost(`files/${fileId}/move`, payload);

                if (response.success) {
                    this.showToast(mstvConfig.i18n.moveSuccess, 'success');
                    this.hideModal();
                    await this.reloadCurrentView();
                    this.clearDetails();
                } else {
                    this.showToast(response.message || mstvConfig.i18n.moveError, 'error');
                }
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'moveError'), 'error');
                console.error('Move files error:', error);
            }
        },

        async moveFolder(folderId, targetParentId) {
            try {
                const payload = {};

                if (targetParentId !== null) {
                    payload.parent_id = targetParentId;
                }

                const response = await this.apiPost(`folders/${folderId}/move`, payload);

                if (response.success) {
                    this.showToast(mstvConfig.i18n.folderMoveSuccess, 'success');
                    this.hideModal();
                    await this.loadBrowser(this.state.currentFolder, 1, { clearSearchInput: true });
                    this.clearDetails();
                } else {
                    this.showToast(response.message || mstvConfig.i18n.folderMoveError, 'error');
                }
            } catch (error) {
                this.showToast(this.apiErrorMessage(error, 'folderMoveError'), 'error');
                console.error('Move folder error:', error);
            }
        },

        async handleInternalFileDrop(targetFolderId) {
            if (!this.state.draggedItem || this.state.draggedItem.type !== 'files') {
                return;
            }

            const fileId = this.state.draggedItem.id;
            this.state.draggedItem = null;
            this.clearDropTargets();

            await this.moveFile(fileId, targetFolderId);
        },

        downloadFile(fileId) {
            const files = this.state.files.find(f => f.id === fileId);
            if (!files) return;

            const downloadUrl = this.normalizeSameOriginUrl(files.download_url);

            if (!this.isFileAvailable(files) || !downloadUrl) {
                this.showToast(mstvConfig.i18n.fileMissingDesc, 'warning');
                return;
            }

            const link = document.createElement('a');
            link.href = downloadUrl;
            link.download = files.display_name;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        },

        previewFile(fileId) {
            const files = this.state.files.find(f => f.id === fileId);
            if (!files) return;

            if (!files.is_previewable) {
                this.showToast(mstvConfig.i18n.previewUnavailable, 'warning');
                return;
            }

            const previewUrl = this.normalizeSameOriginUrl(files.preview_url);

            if (!this.isFileAvailable(files) || !previewUrl) {
                this.showToast(mstvConfig.i18n.fileMissingDesc, 'warning');
                return;
            }

            this._previewReturnFocus = document.activeElement;
            this.elements.previewContainer.innerHTML = '';

            if (this.elements.previewTitle) {
                this.elements.previewTitle.textContent = files.display_name || '';
            }
            if (this.elements.previewMeta) {
                const meta = [files.file_size_formatted, files.created_at_human].filter(Boolean).join(' · ');
                this.elements.previewMeta.textContent = meta;
            }

            if (files.mime_type === 'application/pdf') {
                const iframe = document.createElement('iframe');
                iframe.src = previewUrl;
                iframe.style.width = '100%';
                iframe.style.height = '100%';
                iframe.style.border = 'none';
                this.elements.previewContainer.appendChild(iframe);
            } else {
                const img = document.createElement('img');
                img.src = previewUrl;
                img.alt = files.display_name;
                this.elements.previewContainer.appendChild(img);
            }

            if (this.elements.previewDownload) {
                this.elements.previewDownload.onclick = () => this.downloadFile(fileId);
            }
            this.elements.previewModal.classList.add('active');
            this.syncDialogAccessibility();
            this.elements.previewModal.querySelector('.pdm-preview-close')?.focus();
        },

        hidePreview() {
            const modal = this.elements.previewModal;
            if (!modal || !modal.classList.contains('active')) return;
            modal.classList.remove('active');
            this.elements.previewContainer.innerHTML = '';
            if (this.elements.previewTitle) this.elements.previewTitle.textContent = '';
            if (this.elements.previewMeta) this.elements.previewMeta.textContent = '';
            this.syncDialogAccessibility();
            const target = this._previewReturnFocus;
            this._previewReturnFocus = null;
            if (target && target.isConnected && typeof target.focus === 'function') {
                target.focus({ preventScroll: true });
            }
        },

        async search(query, page = 1) {
            const normalizedQuery = String(query || '').trim();

            if (normalizedQuery.length < 2) {
                this.loadBrowser(this.state.currentFolder, 1);
                return;
            }

            const seq = ++this.state._loadSeq;
            this.state.isLoading = true;
            this.state.isSearchMode = true;
            this.state.searchQuery = normalizedQuery;
            this.state.draggedItem = null;
            this.state.selectedFile = null;
            this.state.selectedFolder = null;
            this.clearDetails();
            this.renderContent();

            try {
                const params = new URLSearchParams({
                    q: normalizedQuery,
                    order_by: this.state.sortBy,
                    order: this.state.sortOrder,
                    page: String(page),
                    per_page: String(this.state.pagination.perPage),
                });

                const response = await this.apiGet(`search?${params}`);

                if (seq !== this.state._loadSeq) return;

                if (response.success) {
                    this.state.folders = response.data.folders;
                    this.state.files = response.data.files;
                    this.state.pagination = this.normalizePagination(response.data.pagination);
                    // Search results span folders; the previous folder's
                    // permission map must not keep gating the toolbar.
                    this.state.permissions = null;
                    this.applyToolbarPermissions();
                    this.syncPerPageSelect();
                    this.renderCompactLocation();
                    if (this.isSidebarDrawerViewport()) {
                        this.closeSidebar();
                    }
                }
            } catch (error) {
                this.showToast(mstvConfig.i18n.errorGeneric, 'error');
                console.error('Search error:', error);
            } finally {
                if (seq === this.state._loadSeq) {
                    this.state.isLoading = false;
                    this.renderContent();
                }
            }
        },

        showUploadOverlay() {
            const overlay = this.elements.uploadOverlay;
            if (!overlay || overlay.classList.contains('active')) return;
            this._uploadReturnFocus = document.activeElement;
            overlay.classList.add('active');
            this.syncDialogAccessibility();
            overlay.focus({ preventScroll: true });
        },

        hideUploadOverlay() {
            const overlay = this.elements.uploadOverlay;
            if (!overlay) return;
            const wasActive = overlay.classList.contains('active');
            overlay.classList.remove('active');
            overlay.querySelector('.pdm-upload-dropzone')?.classList.remove('drag-over');
            if (!wasActive) return;
            this.syncDialogAccessibility();
            const target = this._uploadReturnFocus;
            this._uploadReturnFocus = null;
            if (target && target.isConnected && typeof target.focus === 'function') {
                target.focus({ preventScroll: true });
            }
        },

        showUploadProgress(controller) {
            let el = document.getElementById('pdm-upload-progress');
            if (!el) {
                el = document.createElement('div');
                el.id = 'pdm-upload-progress';
                el.className = 'pdm-upload-progress';
                document.body.appendChild(el);
            }

            el.innerHTML = `
                <span class="pdm-spinner pdm-upload-progress-spinner"></span>
                <span class="pdm-upload-progress-text" id="pdm-upload-progress-text">${this.escapeHtml(mstvConfig.i18n.uploading)}</span>
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-upload-progress-cancel">${mstvConfig.i18n.cancel}</button>
            `;

            el.querySelector('.pdm-upload-progress-cancel')?.addEventListener('click', () => {
                controller.abort();
                this.showToast(mstvConfig.i18n.uploadCancelled, 'info');
            });
        },

        updateUploadProgress(index, total, fileName) {
            const el = document.getElementById('pdm-upload-progress-text');
            if (!el) return;

            const label = total > 1
                ? `${mstvConfig.i18n.uploading} (${index}/${total})`
                : mstvConfig.i18n.uploading;
            el.textContent = `${label} — ${fileName}`;
        },

        hideUploadProgress() {
            document.getElementById('pdm-upload-progress')?.remove();
        },

        async handleFileSelect(files) {
            if (!files || files.length === 0) return;
            if (this.state.isUploading) return;

            this.state.isUploading = true;
            this.hideUploadOverlay();

            const fileList = Array.from(files);
            const controller = new AbortController();
            this.showUploadProgress(controller);

            let anySuccess = false;
            try {
                let index = 0;
                for (const file of fileList) {
                    if (controller.signal.aborted) break;
                    index += 1;
                    this.updateUploadProgress(index, fileList.length, file.name);
                    if (await this.uploadFile(file, controller.signal)) {
                        anySuccess = true;
                    }
                }
            } finally {
                this.hideUploadProgress();
                this.state.isUploading = false;
            }

            if (anySuccess) {
                await this.reloadCurrentView();
            }
        },

        async uploadFile(file, signal = null) {
            if (mstvConfig.maxFileSize > 0 && file.size > mstvConfig.maxFileSize) {
                const msg = mstvConfig.i18n.fileTooLarge
                    .replace('{fileName}', file.name)
                    .replace('{fileSize}', this.formatBytes(file.size))
                    .replace('{maxSize}', this.formatBytes(mstvConfig.maxFileSize));
                this.showToast(msg, 'error');
                return false;
            }

            const formData = new FormData();
            formData.append('file', file);
            formData.append('display_name', file.name.replace(/\.[^/.]+$/, ''));

            if (this.state.currentFolder) {
                formData.append('folder_id', this.state.currentFolder);
            }

            try {
                const response = await fetch(this.buildApiUrl('files/upload'), {
                    method: 'POST',
                    headers: {
                        'X-WP-Nonce': mstvConfig.restNonce,
                    },
                    body: formData,
                    signal,
                });

                const data = await this.parseApiResponse(response);

                if (data.success) {
                    this.showToast(mstvConfig.i18n.uploadSuccess, 'success');
                    return true;
                }
                this.showToast(data.message || mstvConfig.i18n.uploadError, 'error');
                return false;
            } catch (error) {
                if (error.name === 'AbortError') {
                    return false;
                }
                this.showToast(this.apiErrorMessage(error, 'uploadError'), 'error');
                console.error('Upload error:', error);
                return false;
            }
        },

        updateSort(sortBy) {
            this.state.sortBy = sortBy;

            if (this.state.isSearchMode) {
                this.search(this.state.searchQuery, 1);
                return;
            }

            this.loadBrowser(this.state.currentFolder, 1);
        },

        updatePerPage(value) {
            const nextPerPage = parseInt(value, 10);

            if (!this.isValidPerPage(nextPerPage)) {
                this.syncPerPageSelect();
                return;
            }

            this.state.pagination.perPage = nextPerPage;
            this.setStoredBrowserPerPage(nextPerPage);
            this.syncPerPageSelect();

            if (this.state.isSearchMode) {
                this.search(this.state.searchQuery, 1);
                return;
            }

            this.loadBrowser(this.state.currentFolder, 1);
        },

        toggleSortOrder() {
            this.state.sortOrder = this.state.sortOrder === 'ASC' ? 'DESC' : 'ASC';
            this.syncSortOrderButton();

            if (this.state.isSearchMode) {
                this.search(this.state.searchQuery, 1);
                return;
            }

            this.loadBrowser(this.state.currentFolder, 1);
        },

        setViewMode(mode) {
            this.state.viewMode = mode;
            
            if (mode === 'grid') {
                this.elements.viewGridBtn?.classList.add('active');
                this.elements.viewListBtn?.classList.remove('active');
            } else {
                this.elements.viewListBtn?.classList.add('active');
                this.elements.viewGridBtn?.classList.remove('active');
            }

            this.renderContent();
        },

        toggleSidebar() {
            if (!this.isSidebarDrawerViewport()) {
                return;
            }

            this.state.sidebarOpen = !this.state.sidebarOpen;
            this.elements.sidebar?.classList.toggle('open', this.state.sidebarOpen);
            this.elements.sidebarToggle?.setAttribute('aria-expanded', String(this.state.sidebarOpen));
            
            if (this.state.sidebarOpen) {
                this.showBackdrop();
                document.body.classList.add('pdm-no-scroll');
                this.elements.sidebarClose?.focus({ preventScroll: true });
            } else {
                this.hideBackdrop();
                document.body.classList.remove('pdm-no-scroll');
                this.elements.sidebarToggle?.focus({ preventScroll: true });
            }
        },

        closeSidebar() {
            if (this.state.sidebarOpen) {
                const activeInside = this.elements.sidebar?.contains(document.activeElement);
                this.state.sidebarOpen = false;
                this.elements.sidebar?.classList.remove('open');
                this.elements.sidebarToggle?.setAttribute('aria-expanded', 'false');
                this.hideBackdrop();
                document.body.classList.remove('pdm-no-scroll');
                if (activeInside && this.isSidebarDrawerViewport()) {
                    this.elements.sidebarToggle?.focus({ preventScroll: true });
                }
            }
        },

        closeDetails() {
            if (this.state.detailsOpen) {
                const activeInside = this.elements.details?.contains(document.activeElement);
                this.state.detailsOpen = false;
                this.elements.details?.classList.remove('open');
                this.hideBackdrop();
                document.body.classList.remove('pdm-no-scroll');
                if (activeInside) {
                    this.elements.content?.querySelector('.pdm-item.selected, .pdm-list-item.selected')?.focus({ preventScroll: true });
                }
            }
        },

        dismissDetails() {
            if (this.isDetailsDrawerViewport()) {
                this.closeDetails();
            } else {
                this.clearDetails();
            }
        },

        closeMobilePanels() {
            this.closeSidebar();
            this.closeDetails();
        },

        showBackdrop() {
            this.elements.backdrop?.classList.add('active');
        },

        hideBackdrop() {
            this.elements.backdrop?.classList.remove('active');
        },

        openMobileDetails() {
            if (this.isDetailsDrawerViewport()) {
                this.state.detailsOpen = true;
                this.elements.details?.classList.add('open');
                this.showBackdrop();
                document.body.classList.add('pdm-no-scroll');
            }
        },

        toggleFiltersDropdown() {
            const dropdown = this.elements.filtersDropdown;
            if (!dropdown) return;

            const isActive = dropdown.classList.contains('active');
            
            document.querySelectorAll('.pdm-toolbar-filters-dropdown.active').forEach(d => {
                d.classList.remove('active');
            });

            if (!isActive) {
                dropdown.classList.add('active');
                
                if (this.elements.sortSelect && this.elements.filtersSort) {
                    this.elements.filtersSort.value = this.state.sortBy;
                }
                if (this.elements.perPageSelect && this.elements.filtersPerPage) {
                    this.elements.filtersPerPage.value = String(this.state.pagination.perPage);
                }
            }

            this.elements.filtersToggle?.setAttribute('aria-expanded', dropdown.classList.contains('active') ? 'true' : 'false');
        },

        clearDetails() {
            this.state.selectedFile = null;
            this.state.selectedFolder = null;
            this.elements.content?.querySelectorAll('.pdm-item, .pdm-list-item').forEach(el => {
                el.classList.remove('selected');
            });
            this.closeDetails();
            this.elements.details?.classList.add('pdm-details--empty');
            this.renderDetailsPlaceholder();
        },

        renderDetailsPlaceholder() {
            if (!this.elements.details) return;
            const perms = this.state.permissions;
            const readOnly = perms && perms.view !== false && perms.upload === false && perms.manage === false && perms.delete === false;
            this.elements.details.innerHTML = `
                <div class="pdm-details-empty">
                    ${PDMIcons.svg('search', 48, '', 1.5)}
                    <p>${mstvConfig.i18n.selectItem}</p>
                    ${readOnly ? `<p class="pdm-details-hint">${mstvConfig.i18n.viewOnlyHint}</p>` : ''}
                </div>
            `;
        },

        clearDropTargets() {
            document.querySelectorAll('.pdm-drop-target').forEach((el) => {
                el.classList.remove('pdm-drop-target');
            });
        },

        showModal(title, body, footer) {
            const modal = this.elements.modal;
            if (!modal) return;

            const wasActive = modal.classList.contains('active');
            if (!wasActive) {
                this._modalReturnFocus = this._pendingModalTrigger || document.activeElement;
                this._pendingModalTrigger = null;
            }

            this.elements.modalTitle.textContent = title;
            this.elements.modalBody.innerHTML = body;
            this.elements.modalFooter.innerHTML = footer;
            modal.classList.add('active');
            this.syncDialogAccessibility();

            const autofocusTarget = this.elements.modalBody.querySelector('[autofocus], textarea');
            if (autofocusTarget) {
                setTimeout(() => {
                    if (autofocusTarget.isConnected) {
                        autofocusTarget.focus();
                    }
                }, 60);
            } else {
                this.elements.modalContent?.focus({ preventScroll: true });
            }
        },

        hideModal() {
            const modal = this.elements.modal;
            if (!modal || !modal.classList.contains('active')) return;

            modal.classList.remove('active');
            this.syncDialogAccessibility();
            const target = this._modalReturnFocus;
            this._modalReturnFocus = null;
            if (target && target.isConnected && typeof target.focus === 'function') {
                target.focus({ preventScroll: true });
            }
        },

        confirmDialog(message, options = {}) {
            return new Promise((resolve) => {
                const danger = options.danger === true;
                const confirmLabel = options.confirmLabel || mstvConfig.i18n.confirm;
                const body = `<p class="pdm-confirm-message">${this.escapeHtml(message)}</p>`;
                const footer = `
                    <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                    <button type="button" class="pdm-btn ${danger ? 'pdm-btn-danger' : 'pdm-btn-primary'} pdm-confirm-accept">${confirmLabel}</button>
                `;

                this.showModal(options.title || mstvConfig.i18n.confirm, body, footer);

                let settled = false;
                const finish = (result) => {
                    if (settled) return;
                    settled = true;
                    observer.disconnect();
                    this.hideModal();
                    resolve(result);
                };

                // Any dismissal (backdrop, close button, Escape) removes the "active"
                // class through the shared handlers; treat all of them as a cancel.
                const observer = new MutationObserver(() => {
                    if (!this.elements.modal.classList.contains('active')) {
                        finish(false);
                    }
                });
                observer.observe(this.elements.modal, { attributes: true, attributeFilter: ['class'] });

                this.elements.modal.querySelector('.pdm-modal-cancel')?.addEventListener('click', () => finish(false));
                this.elements.modal.querySelector('.pdm-confirm-accept')?.addEventListener('click', () => finish(true));
            });
        },

        showToast(message, type = 'info') {
            const toast = document.createElement('div');
            toast.className = 'pdm-toast';
            toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
            toast.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');

            const iconSvg = type === 'success'
                ? PDMIcons.svg('circle-check', 20)
                : type === 'error'
                ? PDMIcons.svg('circle-x', 20)
                : PDMIcons.svg('info', 20);

            toast.innerHTML = `
                <span class="pdm-toast-icon pdm-toast-icon--${type}">${iconSvg}</span>
                <span class="pdm-toast-message">${this.escapeHtml(message)}</span>
                <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-toast-close" aria-label="${this.escapeHtml(mstvConfig.i18n.close)}">
                    ${PDMIcons.svg('x', 16)}
                </button>
            `;

            this.elements.toastContainer.appendChild(toast);

            toast.querySelector('.pdm-toast-close')?.addEventListener('click', () => {
                toast.remove();
            });

            setTimeout(() => {
                toast.style.animation = 'pdm-slide-in 0.3s ease reverse';
                setTimeout(() => toast.remove(), 300);
            }, 5000);
        },

        /**
         * Shared context-menu factory: renders the given items, clamps the menu
         * inside the viewport, hides any previous menu, and dispatches clicks.
         * Items are { key, label, icon, className?, onClick? } or { divider: true }.
         */
        buildContextMenu(e, items) {
            this.hideContextMenu();

            const trigger = document.activeElement && document.activeElement !== document.body
                ? document.activeElement
                : null;

            const menu = document.createElement('div');
            menu.className = 'context-menu';
            menu.setAttribute('role', 'menu');
            menu.innerHTML = items.map(item => {
                if (item.divider) {
                    return '<div class="context-menu-divider" role="separator"></div>';
                }

                const disabled = !item.onClick || (item.className || '').includes('context-menu-item--disabled');
                return `
                    <button type="button" class="context-menu-item pdm-context-${item.key} ${item.className || ''}" role="menuitem" data-context-action="${item.key}" ${disabled ? 'disabled aria-disabled="true"' : ''}>
                        ${item.icon}
                        ${item.label}
                    </button>
                `;
            }).join('');

            let x = Number(e.clientX || 0);
            let y = Number(e.clientY || 0);
            if (x === 0 && y === 0) {
                const target = e.target && typeof e.target.getBoundingClientRect === 'function' ? e.target : null;
                const rect = target?.getBoundingClientRect?.();
                x = rect ? rect.left + 12 : 24;
                y = rect ? rect.bottom - 4 : 80;
            }

            menu.style.left = `${x}px`;
            menu.style.top = `${y}px`;
            document.body.appendChild(menu);

            const rect = menu.getBoundingClientRect();
            if (rect.right > window.innerWidth) {
                menu.style.left = `${Math.max(10, window.innerWidth - rect.width - 10)}px`;
            }
            if (rect.bottom > window.innerHeight) {
                menu.style.top = `${Math.max(10, window.innerHeight - rect.height - 10)}px`;
            }

            this._contextMenuTrigger = trigger;

            items.forEach(item => {
                if (item.divider || !item.onClick) {
                    return;
                }

                menu.querySelector(`[data-context-action="${item.key}"]`)?.addEventListener('click', () => {
                    const menuTrigger = this._contextMenuTrigger;
                    this.hideContextMenu();
                    this._pendingModalTrigger = menuTrigger;
                    item.onClick();
                    setTimeout(() => {
                        if (this._pendingModalTrigger === menuTrigger) {
                            this._pendingModalTrigger = null;
                        }
                    }, 0);
                });
            });

            document.addEventListener('click', this._boundHideContextMenu);
            menu.addEventListener('keydown', (e) => {
                if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key)) return;
                const menuItems = Array.from(menu.querySelectorAll('button:not([disabled])'));
                if (!menuItems.length) return;
                e.preventDefault();
                const current = menuItems.indexOf(document.activeElement);
                let next = current;
                if (e.key === 'Home') next = 0;
                else if (e.key === 'End') next = menuItems.length - 1;
                else if (e.key === 'ArrowDown') next = Math.min(menuItems.length - 1, current + 1);
                else next = Math.max(0, current - 1);
                menuItems[next]?.focus();
            });
            menu.querySelector('button:not([disabled])')?.focus({ preventScroll: true });
        },

        contextMenuIcon(name) {
            const icons = {
                open: PDMIcons.svg('folder-open', 16),
                preview: PDMIcons.svg('eye', 16),
                download: PDMIcons.svg('download', 16),
                rename: PDMIcons.svg('pencil', 16),
                move: PDMIcons.svg('folder-input', 16),
                delete: PDMIcons.svg('trash-2', 16),
                permissions: PDMIcons.svg('shield-check', 16)
            };

            return icons[name] || '';
        },

        showFolderContextMenu(e, folderId) {
            const icon = name => this.contextMenuIcon(name);

            if (folderId === null) {
                const rootItems = [
                    {
                        key: 'open',
                        label: mstvConfig.i18n.open,
                        icon: icon('open'),
                        onClick: () => this.loadBrowser(null, 1, { clearSearchInput: true })
                    }
                ];

                if (this.state.canManageRootRules) {
                    rootItems.push({
                        key: 'permissions',
                        label: mstvConfig.i18n.permissions,
                        icon: icon('permissions'),
                        onClick: () => this.openFolderPermissions(0, mstvConfig.i18n.rootFolder)
                    });
                }

                this.buildContextMenu(e, rootItems);
                return;
            }

            this.buildContextMenu(e, [
                {
                    key: 'open',
                    label: mstvConfig.i18n.folder,
                    icon: icon('open'),
                    onClick: () => this.loadBrowser(folderId, 1, { clearSearchInput: true })
                },
                {
                    key: 'rename',
                    label: mstvConfig.i18n.rename,
                    icon: icon('rename'),
                    onClick: () => this.showRenameFolderModal(folderId)
                },
                {
                    key: 'move',
                    label: mstvConfig.i18n.move,
                    icon: icon('move'),
                    onClick: () => this.showMoveFolderModal(folderId)
                },
                { divider: true },
                {
                    key: 'delete',
                    label: mstvConfig.i18n.delete,
                    icon: icon('delete'),
                    className: 'context-menu-item--danger',
                    onClick: () => this.deleteFolder(folderId)
                }
            ]);
        },

        showFileContextMenu(e, fileId) {
            const files = this.state.files.find(f => f.id === fileId);
            if (!files) return;

            const isAvailable = this.isFileAvailable(files);
            const icon = name => this.contextMenuIcon(name);
            const items = [];

            if (files.is_previewable) {
                items.push({
                    key: 'preview',
                    label: mstvConfig.i18n.preview,
                    icon: icon('preview'),
                    onClick: () => this.previewFile(fileId)
                });
            }

            items.push(
                {
                    key: 'download',
                    label: mstvConfig.i18n.download,
                    icon: icon('download'),
                    className: isAvailable ? '' : 'context-menu-item--disabled',
                    onClick: isAvailable ? () => this.downloadFile(fileId) : null
                },
                {
                    key: 'rename',
                    label: mstvConfig.i18n.rename,
                    icon: icon('rename'),
                    onClick: () => this.showRenameFileModal(fileId)
                },
                {
                    key: 'move',
                    label: mstvConfig.i18n.move,
                    icon: icon('move'),
                    onClick: () => this.showMoveFileModal(fileId)
                },
                { divider: true },
                {
                    key: 'delete',
                    label: mstvConfig.i18n.delete,
                    icon: icon('delete'),
                    className: 'context-menu-item--danger',
                    onClick: () => this.deleteFile(fileId)
                }
            );

            this.buildContextMenu(e, items);
        },

        hideContextMenu(restoreFocus = false) {
            const trigger = this._contextMenuTrigger;
            this._contextMenuTrigger = null;
            document.querySelectorAll('.context-menu').forEach(menu => menu.remove());
            document.removeEventListener('click', this._boundHideContextMenu);
            if (restoreFocus === true && trigger && trigger.isConnected && typeof trigger.focus === 'function') {
                trigger.focus({ preventScroll: true });
            }
        },

        renderStorageIndicator() {
            const stats = this.state.storageStats;
            if (!stats) return;

            const breakdown = window.PDMHelpers.computeStorageBreakdown(stats);
            const source = stats.disk && typeof stats.disk.source === 'string' ? stats.disk.source : 'volume';
            const accountQuota = breakdown.available && source !== 'volume' && source !== 'host';
            const freeLabelText = accountQuota ? mstvConfig.i18n.availableAccount : mstvConfig.i18n.availableVolume;
            const totalLabelText = accountQuota ? mstvConfig.i18n.capacityAccount : mstvConfig.i18n.capacityVolume;
            const teamVaultBar = document.getElementById('pdm-storage-bar-teamvault');
            const otherBar = document.getElementById('pdm-storage-bar-other');
            const freeBar = document.getElementById('pdm-storage-bar-free');
            const teamVaultEl = document.getElementById('pdm-storage-teamvault');
            const freeEl = document.getElementById('pdm-storage-free');
            const totalEl = document.getElementById('pdm-storage-total');
            const freeLabelEl = document.getElementById('pdm-storage-free-label');
            const totalLabelEl = document.getElementById('pdm-storage-total-label');
            const volumeNoteEl = document.getElementById('pdm-storage-note-volume');
            const accountNoteEl = document.getElementById('pdm-storage-note-account');
            const summaryEl = document.getElementById('pdm-storage-summary');
            const teamVaultText = stats.plugin_used_formatted || '--';
            const freeText = breakdown.available ? (stats.disk_free_formatted || '--') : '--';
            const totalText = breakdown.available ? (stats.disk_total_formatted || '--') : '--';
            const otherText = breakdown.available ? (stats.other_used_formatted || '--') : '--';

            if (teamVaultBar) teamVaultBar.style.width = `${breakdown.teamVaultPercentage}%`;
            if (otherBar) otherBar.style.width = `${breakdown.otherPercentage}%`;
            if (freeBar) freeBar.style.width = `${breakdown.freePercentage}%`;

            if (teamVaultEl) teamVaultEl.textContent = teamVaultText;
            if (freeEl) freeEl.textContent = freeText;
            if (totalEl) totalEl.textContent = totalText;
            if (freeLabelEl) freeLabelEl.textContent = freeLabelText;
            if (totalLabelEl) totalLabelEl.textContent = totalLabelText;
            if (volumeNoteEl) volumeNoteEl.hidden = accountQuota;
            if (accountNoteEl) accountNoteEl.hidden = !accountQuota;

            if (summaryEl) {
                summaryEl.textContent = mstvConfig.isAdmin
                    ? `${mstvConfig.i18n.usedByTeamVault}: ${teamVaultText}. ${mstvConfig.i18n.otherUsage}: ${otherText}. ${freeLabelText}: ${freeText}. ${totalLabelText}: ${totalText}.`
                    : `${mstvConfig.i18n.usedByTeamVault}: ${teamVaultText}.`;
            }
        },

        isFileAvailable(files) {
            return Boolean(files && files.exists_on_disk);
        },

        getFileIconClass(icon) {
            const classes = {
                'pdf': 'pdf',
                'word': 'document',
                'excel': 'spreadsheet',
                'image': 'image',
                'archive': 'archive',
            };
            return classes[icon] || 'document';
        },

        getFileIconSvg(icon, size = 48) {
            if (icon === 'folder') {
                return PDMIcons.svg('folder', size, '', 1.5);
            }

            const svgs = {
                'pdf': PDMIcons.svg('file-text', size, '', 1.5),
                'word': PDMIcons.svg('file-pen', size, '', 1.5),
                'excel': PDMIcons.svg('file-spreadsheet', size, '', 1.5),
                'powerpoint': PDMIcons.svg('file-text', size, '', 1.5),
                'csv': PDMIcons.svg('file-spreadsheet', size, '', 1.5),
                'text': PDMIcons.svg('file-text', size, '', 1.5),
                'code': PDMIcons.svg('file-code', size, '', 1.5),
                'archive': PDMIcons.svg('file-archive', size, '', 1.5),
                'audio': PDMIcons.svg('file-audio', size, '', 1.5),
                'video': PDMIcons.svg('file-video', size, '', 1.5),
                'image': PDMIcons.svg('file-image', size, '', 1.5),
                'default': PDMIcons.svg('file', size, '', 1.5),
            };

            return svgs[icon] || svgs['default'];
        },

        syncPerPageSelect() {
            if (!this.elements.perPageSelect) {
                return;
            }

            this.elements.perPageSelect.value = String(this.state.pagination.perPage);
        },

        syncSortOrderButton() {
            if (!this.elements.sortOrderBtn) {
                return;
            }

            const isDescending = this.state.sortOrder === 'DESC';

            this.elements.sortOrderBtn.classList.toggle('active', isDescending);
            this.elements.sortOrderBtn.setAttribute('aria-pressed', String(isDescending));
        },

        normalizePagination(pagination = {}) {
            return {
                page: Number(pagination.page) || 1,
                perPage: Number(pagination.per_page) || this.state.pagination.perPage,
                totalItems: Number(pagination.total_items) || 0,
                totalPages: Number(pagination.total_pages) || 0,
                hasPrev: Boolean(pagination.has_prev),
                hasNext: Boolean(pagination.has_next),
                fromItem: Number(pagination.from_item) || 0,
                toItem: Number(pagination.to_item) || 0,
            };
        },

        reloadCurrentView(page = this.state.pagination.page) {
            if (this.state.isSearchMode && this.state.searchQuery.length >= 2) {
                return this.search(this.state.searchQuery, page);
            }

            return this.loadBrowser(this.state.currentFolder, page);
        },

        getStoredBrowserPerPage() {
            const storage = this.getLocalStorage();
            const defaultPerPage = Number(mstvConfig.browserPerPage || 50);

            if (!storage) {
                return defaultPerPage;
            }

            const rawValue = storage.getItem('pdmBrowserPerPage');
            const parsedValue = parseInt(rawValue, 10);

            if (!this.isValidPerPage(parsedValue)) {
                return defaultPerPage;
            }

            return parsedValue;
        },

        setStoredBrowserPerPage(value) {
            const storage = this.getLocalStorage();

            if (!storage) {
                return;
            }

            storage.setItem('pdmBrowserPerPage', String(value));
        },

        getLocalStorage() {
            try {
                return window.localStorage;
            } catch (error) {
                return null;
            }
        },

        isValidPerPage(value) {
            return [25, 50, 100, 200].includes(value);
        },

        async apiGet(endpoint) {
            const response = await fetch(this.buildFreshApiUrl(endpoint), {
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': mstvConfig.restNonce,
                },
            });
            return this.parseApiResponse(response);
        },

        async apiPost(endpoint, data) {
            const response = await fetch(this.buildApiUrl(endpoint), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': mstvConfig.restNonce,
                },
                body: JSON.stringify(data),
            });
            return this.parseApiResponse(response);
        },

        async apiPatch(endpoint, data) {
            const response = await fetch(this.buildApiUrl(endpoint), {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': mstvConfig.restNonce,
                },
                body: JSON.stringify(data),
            });
            return this.parseApiResponse(response);
        },

        async apiPut(endpoint, data) {
            const response = await fetch(this.buildApiUrl(endpoint), {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': mstvConfig.restNonce,
                },
                body: JSON.stringify(data),
            });
            return this.parseApiResponse(response);
        },

        async apiDelete(endpoint) {
            const response = await fetch(this.buildApiUrl(endpoint), {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': mstvConfig.restNonce,
                },
            });
            return this.parseApiResponse(response);
        },

        // Permission helpers. When the backend sends no permission map (e.g. a vault with
        // no rules, or older responses) every action is allowed, preserving prior behavior.
        can(action) {
            const perms = this.state.permissions;
            return !perms || perms[action] !== false;
        },

        folderCan(folder, action) {
            const perms = folder && folder.permissions;
            return !perms || perms[action] !== false;
        },

        folderCanManageRules(folder) {
            const perms = folder && folder.permissions;
            if (perms && typeof perms.can_manage_rules === 'boolean') {
                return perms.can_manage_rules;
            }
            return this.folderCan(folder, 'manage');
        },

        apiErrorMessage(error, i18nKey) {
            // Only server-provided API messages reach the user; network and
            // programming errors fall back to the localized generic string.
            if (error && error.isApiError) {
                if (error.code === 'rest_cookie_invalid_nonce' && mstvConfig.i18n.sessionExpired) {
                    return mstvConfig.i18n.sessionExpired;
                }
                if (typeof error.message === 'string' && error.message) {
                    return error.message;
                }
            }
            return mstvConfig.i18n[i18nKey] || mstvConfig.i18n.errorGeneric;
        },

        applyToolbarPermissions() {
            const toggle = (el, allowed) => {
                if (!el) return;
                el.disabled = !allowed;
                el.classList.toggle('pdm-is-hidden', !allowed);
            };

            toggle(this.elements.uploadBtn, this.can('upload'));
            toggle(this.elements.newFolderBtn, this.can('manage'));
            toggle(this.elements.exportBtn, this.can('download'));
            toggle(
                this.elements.homePermissionsBtn,
                this.state.currentFolder === null && !this.state.isSearchMode && this.state.canManageRootRules
            );
            toggle(this.elements.bulkDownloadBtn, this.can('download'));
            toggle(this.elements.bulkMoveBtn, this.can('manage'));
            toggle(this.elements.bulkDeleteBtn, this.can('delete'));
        },

        async openFolderPermissions(folderId, folderName) {
            try {
                const res = await this.apiGet(`folders/${folderId}/permissions`);
                if (!res.success) {
                    this.showToast(mstvConfig.i18n.errorGeneric, 'error');
                    return;
                }

                this._perm = {
                    folderId,
                    folderName: folderName || '',
                    actions: res.data.available_actions,
                    defaultAccessOpen: !!res.data.default_access_open,
                    canManageRootRules: !!res.data.can_manage_root_rules,
                    groups: res.data.groups || [],
                    rules: (res.data.rules || []).map(r => ({
                        principal_type: r.principal_type,
                        principal_id: r.principal_id,
                        principal_label: r.principal_label,
                        actions: new Set(r.actions || []),
                    })),
                };

                this.renderPermissionsModal();
            } catch (e) {
                this.showToast(mstvConfig.i18n.errorGeneric, 'error');
            }
        },
    };

    window.PDM = PDM;
})();
