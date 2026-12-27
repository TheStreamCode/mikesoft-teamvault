(function() {
    'use strict';

    if (!window.PDM) {
        return;
    }

    Object.assign(window.PDM, {
        buildApiUrl(endpoint) {
            return window.PDMHelpers.buildApiUrl(endpoint, mstvConfig.restUrl);
        },

        buildFreshApiUrl(endpoint) {
            const url = new URL(this.buildApiUrl(endpoint), window.location.href);
            url.searchParams.set('_mstv', String(Date.now()));
            return url.toString();
        },

        escapeHtml(text) {
            return window.PDMHelpers.escapeHtml(text);
        },

        normalizeSameOriginUrl(value) {
            return window.PDMHelpers.normalizeSameOriginUrl(value, window.location.href);
        },

        formatBytes(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
        },

        debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        },

        isExternalFileDrag(event) {
            const types = Array.from(event.dataTransfer?.types || []);

            if (!types.includes('Files')) {
                return false;
            }

            return !types.includes('text/plain');
        },

        initSettingsPage() {
            const navLinks = Array.from(document.querySelectorAll('.tv-settings-nav a[href^="#"]'));
            const sections = navLinks
                .map(link => document.getElementById(link.getAttribute('href').slice(1)))
                .filter(Boolean);
            const setActiveSection = (id) => {
                navLinks.forEach(link => {
                    const active = link.getAttribute('href') === `#${id}`;
                    link.classList.toggle('active', active);
                    if (active) {
                        link.setAttribute('aria-current', 'true');
                    } else {
                        link.removeAttribute('aria-current');
                    }
                });
            };

            navLinks.forEach(link => {
                link.addEventListener('click', () => setActiveSection(link.getAttribute('href').slice(1)));
            });

            if (sections.length) {
                if ('IntersectionObserver' in window) {
                    const observer = new IntersectionObserver((entries) => {
                        entries.forEach(entry => {
                            if (entry.isIntersecting) {
                                setActiveSection(entry.target.id);
                            }
                        });
                    }, { rootMargin: '-20% 0px -65% 0px', threshold: 0 });
                    sections.forEach(section => observer.observe(section));
                }
                setActiveSection(sections[0].id);
            }

            const whitelistCheckbox = document.getElementById('mstv_use_user_whitelist');
            const whitelistField = document.querySelector('.pdm-user-whitelist-field');
            const userSearch = document.getElementById('pdm-user-search');
            const userResults = document.getElementById('pdm-user-results');
            const allowedUsersContainer = document.getElementById('pdm-allowed-users');
            const noUsersMsg = document.getElementById('pdm-no-users');

            if (whitelistCheckbox && whitelistField) {
                whitelistCheckbox.addEventListener('change', () => {
                    whitelistField.classList.toggle('pdm-hidden', !whitelistCheckbox.checked);
                });
            }

            if (userSearch && userResults) {
                this.bindUserSearch({
                    input: userSearch,
                    results: userResults,
                    render: user => `
                        <div class="pdm-user-result" data-pdm-user-id="${user.id}" data-pdm-user-label="${this.escapeHtml(user.display_name)}" data-user-login="${this.escapeHtml(user.login)}">
                            <div class="pdm-user-result-avatar">${this.escapeHtml(user.display_name.charAt(0).toUpperCase())}</div>
                            <div class="pdm-user-result-info">
                                <div class="pdm-user-result-name">${this.escapeHtml(user.display_name)}</div>
                                <div class="pdm-user-result-login">${this.escapeHtml(user.login)}</div>
                            </div>
                        </div>
                    `,
                    renderEmpty: () => `<div class="pdm-user-result" style="pointer-events: none; opacity: 0.6;">${mstvConfig.i18n.userNotFound}</div>`,
                    onShown: shown => userResults.classList.toggle('active', shown),
                    onPick: (id, label, option) => {
                        if (allowedUsersContainer.querySelector(`[data-user-id="${id}"]`)) {
                            alert(mstvConfig.i18n.userAlreadyInList);
                            return;
                        }

                        this.addUserTag(id, label, option.dataset.userLogin || '');
                        userSearch.value = '';
                        userResults.classList.remove('active');
                        userResults.innerHTML = '';
                    }
                });

                document.addEventListener('click', (e) => {
                    if (!e.target.closest('.pdm-user-search')) {
                        userResults.classList.remove('active');
                    }
                });
            }

            if (allowedUsersContainer) {
                allowedUsersContainer.addEventListener('click', (e) => {
                    const removeBtn = e.target.closest('.pdm-remove-user');
                    if (removeBtn) {
                        const tag = removeBtn.closest('.pdm-user-tag');
                        if (tag) {
                            tag.remove();
                            this.updateNoUsersMessage();
                        }
                    }
                });
            }
        },

        addUserTag(rawUserId, userName, userLogin) {
            const userId = parseInt(rawUserId, 10);
            const allowedUsersContainer = document.getElementById('pdm-allowed-users');
            const noUsersMsg = document.getElementById('pdm-no-users');

            if (!allowedUsersContainer) return;

            const tag = document.createElement('div');
            tag.className = 'pdm-user-tag';
            tag.dataset.userId = userId;
            tag.innerHTML = `
                <span class="pdm-user-name">${this.escapeHtml(userName)} (${this.escapeHtml(userLogin)})</span>
                <button type="button" class="pdm-btn pdm-btn-icon pdm-btn-ghost pdm-remove-user" title="${this.escapeHtml(mstvConfig.i18n.remove)}" aria-label="${this.escapeHtml(mstvConfig.i18n.remove)}">
                    ${PDMIcons.svg('x', 14)}
                </button>
                <input type="hidden" name="mstv_allowed_users[]" value="${userId}">
            `;

            allowedUsersContainer.appendChild(tag);

            if (noUsersMsg) {
                noUsersMsg.classList.add('pdm-hidden');
            }
        },

        updateNoUsersMessage() {
            const allowedUsersContainer = document.getElementById('pdm-allowed-users');
            const noUsersMsg = document.getElementById('pdm-no-users');

            if (!allowedUsersContainer || !noUsersMsg) return;

            const userTags = allowedUsersContainer.querySelectorAll('.pdm-user-tag');
            noUsersMsg.classList.toggle('pdm-hidden', userTags.length !== 0);
        },

        showExportModal() {
            const hasFolders = Array.isArray(this.state.folderTree) && this.state.folderTree.length > 0;
            const defaultMode = 'all';
            const preselectedFolders = this.state.currentFolder === null ? [] : [this.state.currentFolder];
            const exportTreeHtml = hasFolders
                ? this.buildExportFolderTreeHtml(this.state.folderTree, new Set(preselectedFolders))
                : `<p class="pdm-export-empty">${mstvConfig.i18n.noFoldersAvailable}</p>`;

            const body = `
                <div class="pdm-export-options">
                    <label class="pdm-export-choice">
                        <input type="radio" name="pdm-export-mode" value="all" ${defaultMode === 'all' ? 'checked' : ''}>
                        <span>
                            <strong>${mstvConfig.i18n.exportAll}</strong>
                            <small>${mstvConfig.i18n.exportAllDesc}</small>
                        </span>
                    </label>
                    <label class="pdm-export-choice ${hasFolders ? '' : 'pdm-export-choice--disabled'}">
                        <input type="radio" name="pdm-export-mode" value="selection" ${hasFolders ? '' : 'disabled'}>
                        <span>
                            <strong>${mstvConfig.i18n.exportSelectedFolders}</strong>
                            <small>${mstvConfig.i18n.exportSelectedFoldersDesc}</small>
                        </span>
                    </label>
                    <div class="pdm-export-folder-tree" ${defaultMode === 'selection' ? '' : 'hidden'}>
                        <div class="pdm-export-folder-tree-inner">
                            ${exportTreeHtml}
                        </div>
                    </div>
                </div>
            `;

            const footer = `
                <button type="button" class="pdm-btn pdm-btn-secondary pdm-modal-cancel">${mstvConfig.i18n.cancel}</button>
                <button type="button" class="pdm-btn pdm-btn-primary pdm-export-confirm">
                    ${PDMIcons.svg('download', 18)}
                    <span>${mstvConfig.i18n.export}</span>
                </button>
            `;

            this.showModal(mstvConfig.i18n.export, body, footer);

            const confirmBtn = this.elements.modal.querySelector('.pdm-export-confirm');
            const cancelBtn = this.elements.modal.querySelector('.pdm-modal-cancel');
            const modeInputs = this.elements.modal.querySelectorAll('input[name="pdm-export-mode"]');
            const folderTree = this.elements.modal.querySelector('.pdm-export-folder-tree');

            modeInputs.forEach((input) => {
                input.addEventListener('change', () => {
                    if (!folderTree) {
                        return;
                    }

                    folderTree.hidden = input.value !== 'selection' || !input.checked;
                });
            });

            confirmBtn?.addEventListener('click', () => {
                const selectedMode = this.elements.modal.querySelector('input[name="pdm-export-mode"]:checked')?.value || defaultMode;
                const selectedFolderIds = selectedMode === 'selection'
                    ? Array.from(this.elements.modal.querySelectorAll('input[name="pdm-export-folder"]:checked')).map((input) => parseInt(input.value, 10)).filter((id) => Number.isInteger(id) && id > 0)
                    : [];

                if (selectedMode === 'selection' && selectedFolderIds.length === 0) {
                    this.showToast(mstvConfig.i18n.exportNoFoldersSelected, 'warning');
                    return;
                }

                this.hideModal();
                this.startExport({
                    mode: selectedMode,
                    folderIds: selectedFolderIds,
                });
            });

            cancelBtn?.addEventListener('click', () => this.hideModal());
        },

        buildExportFolderTreeHtml(folders, selectedIds = new Set()) {
            if (!Array.isArray(folders) || folders.length === 0) {
                return '';
            }

            return folders.map((folder) => {
                const isChecked = selectedIds.has(folder.id);
                const childrenHtml = folder.children?.length
                    ? `<div class="pdm-export-folder-children">${this.buildExportFolderTreeHtml(folder.children, selectedIds)}</div>`
                    : '';

                return `
                    <div class="pdm-export-folder-node">
                        <label class="pdm-export-folder-option">
                            <input type="checkbox" name="pdm-export-folder" value="${folder.id}" ${isChecked ? 'checked' : ''}>
                            <span>${this.escapeHtml(folder.name)}</span>
                        </label>
                        ${childrenHtml}
                    </div>
                `;
            }).join('');
        },

        startExport(options = {}) {
            const mode = options.mode || 'all';
            const folderIds = Array.isArray(options.folderIds) ? options.folderIds : [];
            const fileIds = Array.isArray(options.fileIds) ? options.fileIds : [];
            const actionUrl = this.normalizeSameOriginUrl(mstvConfig.actionUrl);

            if (!actionUrl) {
                this.showToast(mstvConfig.i18n.errorGeneric, 'error');
                return;
            }

            this.showToast(mstvConfig.i18n.exporting, 'info');

            const exportConfig = {
                selection: ['mstv_export_selection', 'mstv_export_selection_nonce', mstvConfig.exportSelectionNonce],
                files: ['mstv_export_files', 'mstv_export_files_nonce', mstvConfig.exportFilesNonce],
                all: ['mstv_export_all', 'mstv_stream_nonce', mstvConfig.streamNonce],
            };
            const [actionName, nonceName, nonceValue] = exportConfig[mode] || exportConfig.all;

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = actionUrl;
            form.target = '_blank';
            form.style.display = 'none';

            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = actionName;
            form.appendChild(actionInput);

            const nonceInput = document.createElement('input');
            nonceInput.type = 'hidden';
            nonceInput.name = nonceName;
            nonceInput.value = nonceValue;
            form.appendChild(nonceInput);

            if (mode === 'selection') {
                folderIds.forEach((selectedFolderId) => {
                    const folderInput = document.createElement('input');
                    folderInput.type = 'hidden';
                    folderInput.name = 'folder_ids[]';
                    folderInput.value = String(selectedFolderId);
                    form.appendChild(folderInput);
                });
            }

            if (mode === 'files') {
                fileIds.forEach((selectedFileId) => {
                    const fileInput = document.createElement('input');
                    fileInput.type = 'hidden';
                    fileInput.name = 'file_ids[]';
                    fileInput.value = String(selectedFileId);
                    form.appendChild(fileInput);
                });
            }

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);

            // The download streams in a new tab with no feedback channel:
            // report that the export started rather than a fake success.
            this.showToast(mstvConfig.i18n.exporting, 'info');
        },
    });

    document.addEventListener('DOMContentLoaded', () => {
        if (document.getElementById('pdm-app')) {
            window.PDM.init();
        }

        if (document.querySelector('.pdm-settings-wrapper')) {
            window.PDM.initSettingsPage();
        }

        if (document.getElementById('mstv-groups-app')) {
            window.PDM.initGroupsPage();
        }

        if (document.getElementById('mstv-quotas-app')) {
            window.PDM.initQuotasPage();
        }

        if (document.getElementById('mstv-reports-app')) {
            window.PDM.initReportsPage();
        }

        if (document.getElementById('mstv-notifications-app')) {
            window.PDM.initNotificationsPage();
        }

        document.querySelectorAll('form[data-mstv-confirm]').forEach((form) => {
            form.addEventListener('submit', async (event) => {
                if (form.dataset.mstvConfirmed === '1') {
                    return;
                }

                event.preventDefault();
                const message = form.dataset.mstvConfirm || '';
                const confirmLabel = form.dataset.mstvConfirmLabel || mstvConfig.i18n.confirm;
                let confirmed = false;

                if (window.PDM && typeof window.PDM.confirmDialog === 'function') {
                    window.PDM.cacheModalElements();
                    confirmed = await window.PDM.confirmDialog(message, { danger: true, confirmLabel });
                } else {
                    confirmed = window.confirm(message);
                }

                if (confirmed) {
                    form.dataset.mstvConfirmed = '1';
                    HTMLFormElement.prototype.submit.call(form);
                }
            });
        });

        document.querySelectorAll('.pdm-logs-toolbar select').forEach((select) => {
            select.addEventListener('change', () => {
                select.form?.requestSubmit ? select.form.requestSubmit() : select.form?.submit();
            });
        });
    });
})();
