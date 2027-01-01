(function ($) {
	'use strict';

	const cfg = window.JaamAttrGroups;
	if (!cfg) {
		return;
	}

	const i18n = cfg.i18n || {};

	function normSlug(value) {
		const raw = String(value || '').trim();
		try {
			return decodeURIComponent(raw).toLowerCase();
		} catch (e) {
			return raw.toLowerCase();
		}
	}

	function fmt(template, ...args) {
		let pos = 0;
		return String(template || '').replace(/%(\d+)\$[ds]|%[ds]/g, (match, index) => {
			const i = index ? parseInt(index, 10) - 1 : pos++;
			return i >= 0 && i < args.length ? String(args[i]) : match;
		});
	}

	function el(tag, className, text) {
		const node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (typeof text === 'string') {
			node.textContent = text;
		}
		return node;
	}

	/* -------------------------------------------------------------------------
	 * Mode 1: Products -> Attribute Groups Management Screen
	 * ---------------------------------------------------------------------- */
	function initManager() {
		const groupsRoot = document.getElementById('jaam-ag-groups');
		const poolRoot = document.getElementById('jaam-ag-pool');
		const statsRoot = document.getElementById('jaam-ag-stats');
		const noticeEl = document.getElementById('jaam-ag-notice');
		const dirtyEl = document.getElementById('jaam-ag-dirty');
		const saveBtn = document.getElementById('jaam-ag-save');
		const addGroupBtn = document.getElementById('jaam-ag-add-group');
		const searchInput = document.getElementById('jaam-ag-search');
		const filterBtns = Array.from(document.querySelectorAll('.jaam-ag-filters button'));

		if (!groupsRoot || !poolRoot || !saveBtn) {
			return;
		}

		const attrByNorm = new Map();
		(cfg.attributes || []).forEach((attr) => {
			attrByNorm.set(normSlug(attr.slug), attr);
		});

		let groups = (cfg.groups || []).map((g) => ({
			title: String(g.title || ''),
			attributes: Array.isArray(g.attributes) ? g.attributes.slice() : [],
			collapsed: false,
		}));
		let revision = String(cfg.revision || '');
		let activeIndex = groups.length ? 0 : -1;
		let poolFilter = 'unassigned';
		let query = '';
		let dirty = false;
		let saving = false;

		function setNotice(message, type) {
			if (!message) {
				noticeEl.hidden = true;
				return;
			}
			noticeEl.hidden = false;
			noticeEl.className = 'jaam-ag-notice ' + (type === 'error' ? 'is-error' : 'is-success');
			noticeEl.textContent = message;
		}

		function setDirty(next) {
			dirty = next;
			dirtyEl.textContent = dirty ? i18n.unsavedBadge : i18n.savedBadge;
			dirtyEl.classList.toggle('is-dirty', dirty);
		}

		function assignedMap() {
			const map = new Map();
			groups.forEach((group, idx) => {
				group.attributes.forEach((slug) => {
					map.set(normSlug(slug), idx);
				});
			});
			return map;
		}

		function renderStats() {
			const map = assignedMap();
			const totalAttrs = (cfg.attributes || []).length;
			const assignedCount = map.size;
			const unassignedCount = Math.max(0, totalAttrs - assignedCount);

			statsRoot.replaceChildren();
			statsRoot.append(
				el('span', 'jaam-ag-stat', groups.length + ' ' + i18n.countGroups),
				el('span', 'jaam-ag-stat', assignedCount + ' ' + i18n.countAssigned),
				el(
					'span',
					'jaam-ag-stat' + (unassignedCount > 0 ? ' is-warn' : ''),
					unassignedCount + ' ' + i18n.countUnassigned
				)
			);
		}

		function assignAttrToGroup(slug, targetIdx) {
			if (targetIdx < 0 || !groups[targetIdx]) {
				return;
			}
			const norm = normSlug(slug);
			const meta = attrByNorm.get(norm);
			const canonical = meta ? meta.slug : slug;

			groups.forEach((group) => {
				group.attributes = group.attributes.filter((item) => normSlug(item) !== norm);
			});
			groups[targetIdx].attributes.push(canonical);
			groups[targetIdx].collapsed = false;
			activeIndex = targetIdx;
			setDirty(true);
			renderAll();
		}

		function removeAttrFromGroup(groupIdx, attrIdx) {
			if (!groups[groupIdx]) {
				return;
			}
			groups[groupIdx].attributes.splice(attrIdx, 1);
			setDirty(true);
			renderAll();
		}

		function moveGroup(fromIdx, toIdx) {
			if (toIdx < 0 || toIdx >= groups.length || fromIdx === toIdx) {
				return;
			}
			const [moved] = groups.splice(fromIdx, 1);
			groups.splice(toIdx, 0, moved);
			if (activeIndex === fromIdx) {
				activeIndex = toIdx;
			} else if (activeIndex >= 0) {
				if (fromIdx < activeIndex && toIdx >= activeIndex) {
					activeIndex -= 1;
				} else if (fromIdx > activeIndex && toIdx <= activeIndex) {
					activeIndex += 1;
				}
			}
			setDirty(true);
			renderAll();
		}

		function moveAttr(groupIdx, fromIdx, toIdx) {
			const list = groups[groupIdx] && groups[groupIdx].attributes;
			if (!list || toIdx < 0 || toIdx >= list.length || fromIdx === toIdx) {
				return;
			}
			const [moved] = list.splice(fromIdx, 1);
			list.splice(toIdx, 0, moved);
			setDirty(true);
			renderAll();
		}

		function renderGroups() {
			groupsRoot.replaceChildren();
			if (!groups.length) {
				groupsRoot.append(el('div', 'jaam-ag-empty', i18n.noGroups));
				return;
			}

			groups.forEach((group, idx) => {
				const card = el('article', 'jaam-ag-card');
				card.dataset.index = String(idx);
				if (idx === activeIndex) {
					card.classList.add('is-active');
				}
				if (group.collapsed) {
					card.classList.add('is-collapsed');
				}

				const head = el('div', 'jaam-ag-card__head');

				const handle = el('span', 'jaam-ag-handle', '⋮⋮');
				handle.title = i18n.dragHint;
				handle.setAttribute('aria-hidden', 'true');

				const dot = el('span', 'jaam-ag-dot');
				dot.setAttribute('aria-hidden', 'true');

				const input = el('input', 'jaam-ag-title-input');
				input.type = 'text';
				input.value = group.title;
				input.placeholder = i18n.titlePlaceholder;
				input.setAttribute('aria-label', i18n.titlePlaceholder);
				input.addEventListener('focus', () => {
					if (activeIndex !== idx) {
						activeIndex = idx;
						Array.from(groupsRoot.querySelectorAll('.jaam-ag-card')).forEach((node, nIdx) => {
							node.classList.toggle('is-active', nIdx === idx);
							const pill = node.querySelector('.jaam-ag-active-pill');
							if (pill) {
								pill.classList.toggle('is-inactive', nIdx !== idx);
								pill.textContent = nIdx === idx ? i18n.activeLabel : i18n.setActiveLabel;
							}
						});
						renderPool();
					}
				});
				input.addEventListener('input', () => {
					groups[idx].title = input.value;
					setDirty(true);
				});

				const activePill = el(
					'button',
					'jaam-ag-active-pill' + (idx === activeIndex ? '' : ' is-inactive'),
					idx === activeIndex ? i18n.activeLabel : i18n.setActiveLabel
				);
				activePill.type = 'button';
				activePill.addEventListener('click', () => {
					activeIndex = idx;
					renderAll();
				});

				const count = el('span', 'jaam-ag-count', group.attributes.length + ' ' + i18n.countAttrs);

				const tools = el('div', 'jaam-ag-card__tools');

				const upBtn = el('button', 'jaam-ag-icon-btn', '↑');
				upBtn.type = 'button';
				upBtn.title = i18n.moveUp;
				upBtn.disabled = idx === 0;
				upBtn.addEventListener('click', () => moveGroup(idx, idx - 1));

				const downBtn = el('button', 'jaam-ag-icon-btn', '↓');
				downBtn.type = 'button';
				downBtn.title = i18n.moveDown;
				downBtn.disabled = idx === groups.length - 1;
				downBtn.addEventListener('click', () => moveGroup(idx, idx + 1));

				const toggleBtn = el('button', 'jaam-ag-icon-btn', group.collapsed ? '＋' : '−');
				toggleBtn.type = 'button';
				toggleBtn.title = i18n.toggleCollapse;
				toggleBtn.addEventListener('click', () => {
					groups[idx].collapsed = !groups[idx].collapsed;
					renderGroups();
					bindSortables();
				});

				const delBtn = el('button', 'jaam-ag-icon-btn is-danger', '×');
				delBtn.type = 'button';
				delBtn.title = i18n.removeGroup;
				delBtn.addEventListener('click', () => {
					if (groups[idx].attributes.length && !window.confirm(i18n.confirmDeleteGroup)) {
						return;
					}
					groups.splice(idx, 1);
					if (activeIndex >= groups.length) {
						activeIndex = groups.length - 1;
					}
					setDirty(true);
					renderAll();
				});

				tools.append(upBtn, downBtn, toggleBtn, delBtn);
				head.append(handle, dot, input, activePill, count, tools);

				const body = el('div', 'jaam-ag-card__body');
				const list = el('ul', 'jaam-ag-attrs');
				list.dataset.groupIndex = String(idx);

				if (!group.attributes.length) {
					list.append(el('li', 'jaam-ag-empty', i18n.emptyGroup));
				} else {
					group.attributes.forEach((slug, aIdx) => {
						const meta = attrByNorm.get(normSlug(slug));
						const row = el('li', 'jaam-ag-attr-row');
						row.dataset.slug = slug;

						const aHandle = el('span', 'jaam-ag-handle', '⋮');
						aHandle.title = i18n.dragHint;
						aHandle.setAttribute('aria-hidden', 'true');

						const name = el('span', 'jaam-ag-attr-row__name', meta ? meta.label : slug);
						const slugTag = el('span', 'jaam-ag-attr-row__slug', normSlug(slug));

						const aUp = el('button', 'jaam-ag-icon-btn', '↑');
						aUp.type = 'button';
						aUp.title = i18n.moveUp;
						aUp.disabled = aIdx === 0;
						aUp.addEventListener('click', () => moveAttr(idx, aIdx, aIdx - 1));

						const aDown = el('button', 'jaam-ag-icon-btn', '↓');
						aDown.type = 'button';
						aDown.title = i18n.moveDown;
						aDown.disabled = aIdx === group.attributes.length - 1;
						aDown.addEventListener('click', () => moveAttr(idx, aIdx, aIdx + 1));

						const aDel = el('button', 'jaam-ag-icon-btn is-danger', '×');
						aDel.type = 'button';
						aDel.title = i18n.removeAttr;
						aDel.addEventListener('click', () => removeAttrFromGroup(idx, aIdx));

						row.append(aHandle, name, slugTag, aUp, aDown, aDel);
						list.append(row);
					});
				}

				function hasAttrDrag(event) {
					return Boolean(
						event.dataTransfer &&
						Array.from(event.dataTransfer.types || []).includes('text/jaam-attr-slug')
					);
				}
				card.addEventListener('dragover', (event) => {
					if (!hasAttrDrag(event)) {
						return;
					}
					event.preventDefault();
					card.classList.add('is-drag-over');
				});
				card.addEventListener('dragleave', (event) => {
					if (!card.contains(event.relatedTarget)) {
						card.classList.remove('is-drag-over');
					}
				});
				card.addEventListener('drop', (event) => {
					if (!hasAttrDrag(event)) {
						return;
					}
					event.preventDefault();
					card.classList.remove('is-drag-over');
					const slug = event.dataTransfer ? event.dataTransfer.getData('text/jaam-attr-slug') : '';
					if (slug) {
						assignAttrToGroup(slug, idx);
					}
				});

				body.append(list);
				card.append(head, body);
				groupsRoot.append(card);
			});
		}

		function renderPool() {
			const map = assignedMap();
			const q = query.trim().toLowerCase();
			poolRoot.replaceChildren();

			const filtered = (cfg.attributes || []).filter((attr) => {
				const isAssigned = map.has(normSlug(attr.slug));
				if (poolFilter === 'unassigned' && isAssigned) {
					return false;
				}
				if (!q) {
					return true;
				}
				return (
					attr.label.toLowerCase().includes(q) ||
					normSlug(attr.slug).includes(q)
				);
			});

			if (!filtered.length) {
				const msg = poolFilter === 'unassigned' && !q ? i18n.allAssigned : i18n.noResults;
				poolRoot.append(el('div', 'jaam-ag-empty', msg));
				return;
			}

			filtered.forEach((attr) => {
				const norm = normSlug(attr.slug);
				const ownerIdx = map.has(norm) ? map.get(norm) : -1;
				const item = el('div', 'jaam-ag-pool-item');
				item.draggable = true;
				item.addEventListener('dragstart', (event) => {
					if (event.dataTransfer) {
						event.dataTransfer.setData('text/jaam-attr-slug', attr.slug);
						event.dataTransfer.effectAllowed = 'copyMove';
					}
				});

				const metaWrap = el('div', 'jaam-ag-pool-item__meta');
				metaWrap.append(
					el('span', 'jaam-ag-pool-item__label', attr.label),
					el('span', 'jaam-ag-pool-item__sub', norm)
				);
				if (ownerIdx >= 0 && groups[ownerIdx]) {
					metaWrap.append(
						el('span', 'jaam-ag-pool-item__group', i18n.inGroupPrefix + ' ' + groups[ownerIdx].title)
					);
				}

				const addBtn = el('button', 'jaam-ag-pool-item__add', '+');
				addBtn.type = 'button';
				addBtn.title = activeIndex >= 0 ? i18n.addBtn : i18n.selectGroup;
				addBtn.disabled = activeIndex < 0 || ownerIdx === activeIndex;
				addBtn.addEventListener('click', () => {
					if (activeIndex < 0) {
						setNotice(i18n.selectGroup, 'error');
						return;
					}
					assignAttrToGroup(attr.slug, activeIndex);
				});

				item.append(metaWrap, addBtn);
				poolRoot.append(item);
			});
		}

		let syncTimer = null;

		function scheduleDomSync() {
			if (syncTimer) {
				window.clearTimeout(syncTimer);
			}
			syncTimer = window.setTimeout(() => {
				syncTimer = null;
				syncAttrOrderFromDom();
			}, 0);
		}

		function bindSortables() {
			if (!$.fn.sortable) {
				return;
			}
			const $groups = $(groupsRoot);
			if ($groups.data('ui-sortable')) {
				$groups.sortable('destroy');
			}
			$groups.sortable({
				handle: '.jaam-ag-card__head .jaam-ag-handle',
				items: '> .jaam-ag-card',
				placeholder: 'jaam-ag-sortable-placeholder',
				tolerance: 'pointer',
				stop() {
					const activeRef = activeIndex >= 0 ? groups[activeIndex] : null;
					const nextGroups = [];
					groupsRoot.querySelectorAll('.jaam-ag-card').forEach((card) => {
						const oldIdx = parseInt(card.dataset.index || '-1', 10);
						if (oldIdx >= 0 && groups[oldIdx]) {
							nextGroups.push(groups[oldIdx]);
						}
					});
					groups = nextGroups;
					activeIndex = activeRef ? groups.indexOf(activeRef) : -1;
					setDirty(true);
					window.setTimeout(renderAll, 0);
				},
			});

			$(groupsRoot)
				.find('.jaam-ag-attrs')
				.each(function () {
					const $list = $(this);
					if ($list.data('ui-sortable')) {
						$list.sortable('destroy');
					}
					$list.sortable({
						connectWith: '.jaam-ag-attrs',
						handle: '.jaam-ag-handle',
						items: '> .jaam-ag-attr-row',
						placeholder: 'jaam-ag-sortable-placeholder',
						tolerance: 'pointer',
						receive() {
							scheduleDomSync();
						},
						update(event, ui) {
							if (!ui.sender) {
								scheduleDomSync();
							}
						},
					});
				});
		}

		function syncAttrOrderFromDom() {
			groupsRoot.querySelectorAll('.jaam-ag-attrs').forEach((listEl) => {
				const gIdx = parseInt(listEl.dataset.groupIndex || '-1', 10);
				if (gIdx < 0 || !groups[gIdx]) {
					return;
				}
				const slugs = [];
				listEl.querySelectorAll('.jaam-ag-attr-row').forEach((row) => {
					if (row.dataset.slug) {
						slugs.push(row.dataset.slug);
					}
				});
				groups[gIdx].attributes = slugs;
			});
			setDirty(true);
			renderAll();
		}

		function renderAll() {
			renderStats();
			renderGroups();
			renderPool();
			bindSortables();
		}

		function setSaving(busy) {
			saving = busy;
			saveBtn.disabled = busy;
			const label = saveBtn.querySelector('.jaam-btn-label');
			const existingSpin = saveBtn.querySelector('.jaam-ag-spinner');
			if (busy) {
				if (!existingSpin) {
					saveBtn.prepend(el('span', 'jaam-ag-spinner'));
				}
				if (label) {
					label.textContent = i18n.saving;
				}
			} else {
				if (existingSpin) {
					existingSpin.remove();
				}
				if (label) {
					label.textContent = i18n.saveChanges;
				}
			}
		}

		async function save() {
			if (saving) {
				return;
			}
			if (syncTimer) {
				window.clearTimeout(syncTimer);
				syncTimer = null;
				syncAttrOrderFromDom();
			}
			const cleanPayload = groups.map((g) => ({
				title: String(g.title || '').trim(),
				attributes: g.attributes.slice(),
			}));
			const emptyIdx = cleanPayload.findIndex((g) => !g.title);
			if (emptyIdx >= 0) {
				setNotice(i18n.emptyTitleError, 'error');
				const emptyInput = groupsRoot.querySelectorAll('.jaam-ag-title-input')[emptyIdx];
				if (emptyInput) {
					emptyInput.focus();
					emptyInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
				}
				return;
			}
			setSaving(true);
			setNotice('');
			try {
				const body = new URLSearchParams();
				body.set('action', 'jaam_save_attribute_groups');
				body.set('nonce', cfg.nonce);
				body.set('revision', revision);
				body.set('groups', JSON.stringify(cleanPayload));

				const res = await fetch(cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString(),
				});
				const json = await res.json();
				if (!res.ok || !json || !json.success) {
					const msg =
						(json && json.data && (json.data.message || json.data)) || i18n.saveError;
					if (json && json.data && json.data.revision) {
						revision = String(json.data.revision);
					}
					setNotice(String(msg), 'error');
					return;
				}
				revision = String(json.data.revision || revision);
				const collapsedStates = groups.map((g) => g.collapsed);
				groups = (json.data.groups || []).map((g, idx) => ({
					title: String(g.title || ''),
					attributes: Array.isArray(g.attributes) ? g.attributes.slice() : [],
					collapsed: Boolean(collapsedStates[idx]),
				}));
				if (activeIndex >= groups.length) {
					activeIndex = groups.length - 1;
				}
				setDirty(false);
				renderAll();
				setNotice(json.data.message || i18n.saved, 'success');
			} catch (err) {
				setNotice(i18n.saveError, 'error');
			} finally {
				setSaving(false);
			}
		}

		addGroupBtn.addEventListener('click', () => {
			groups.push({
				title: i18n.groupFallback + ' ' + (groups.length + 1),
				attributes: [],
				collapsed: false,
			});
			activeIndex = groups.length - 1;
			setDirty(true);
			renderAll();
			const inputs = groupsRoot.querySelectorAll('.jaam-ag-title-input');
			const last = inputs[inputs.length - 1];
			if (last) {
				last.focus();
				last.select();
				last.scrollIntoView({ behavior: 'smooth', block: 'center' });
			}
		});

		saveBtn.addEventListener('click', save);

		searchInput.addEventListener('input', () => {
			query = searchInput.value;
			renderPool();
		});

		filterBtns.forEach((btn) => {
			btn.addEventListener('click', () => {
				poolFilter = btn.dataset.filter || 'unassigned';
				filterBtns.forEach((other) => {
					const isActive = other === btn;
					other.classList.toggle('is-active', isActive);
					other.setAttribute('aria-selected', isActive ? 'true' : 'false');
				});
				renderPool();
			});
		});

		document.addEventListener('keydown', (event) => {
			if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
				event.preventDefault();
				save();
			}
		});

		window.addEventListener('beforeunload', (event) => {
			if (dirty) {
				event.preventDefault();
				event.returnValue = i18n.leaveConfirm;
			}
		});

		setDirty(false);
		renderAll();
	}

	/* -------------------------------------------------------------------------
	 * Mode 2: WooCommerce Product Edit Screen Bulk-Add Toolbar
	 * ---------------------------------------------------------------------- */
	function initProductToolbar() {
		const bar = document.getElementById('jaam-attr-group-bar');
		const container = document.getElementById('product_attributes');
		if (!bar || !container) {
			return;
		}

		// Move toolbar right below the top WooCommerce attribute actions bar.
		const topToolbar = container.querySelector('.toolbar-top');
		if (topToolbar && topToolbar.parentNode) {
			topToolbar.insertAdjacentElement('afterend', bar);
		}

		const select = document.getElementById('jaam-attr-group-select');
		const addBtn = document.getElementById('jaam-add-attr-group-btn');
		const varCheckbox = document.getElementById('jaam-attr-group-variation');
		const varLabel = varCheckbox ? varCheckbox.closest('.jaam-attr-group-bar__check') : null;
		const statusEl = document.getElementById('jaam-attr-group-status');
		const productTypeEl = document.getElementById('product-type');
		if (!select || !addBtn || !statusEl) {
			return;
		}

		function syncVariationControl() {
			if (!varCheckbox || !varLabel) {
				return;
			}
			const isVariable = Boolean(productTypeEl && productTypeEl.value === 'variable');
			varLabel.hidden = !isVariable;
			varCheckbox.disabled = !isVariable;
			if (!isVariable) {
				varCheckbox.checked = false;
			}
		}

		function setStatus(message, kind) {
			if (!message) {
				statusEl.hidden = true;
				return;
			}
			statusEl.hidden = false;
			statusEl.className = 'jaam-attr-group-bar__status is-' + kind;
			statusEl.textContent = message;
		}

		function currentProductTaxonomies() {
			const list = [];
			const seen = new Set();
			container.querySelectorAll('.product_attributes .woocommerce_attribute').forEach((row) => {
				const tax = row.getAttribute('data-taxonomy') || '';
				const hiddenName = row.querySelector('input[name^="attribute_names["]');
				const candidate = tax || (hiddenName ? hiddenName.value : '');
				if (!candidate) {
					return;
				}
				const norm = normSlug(candidate);
				if (!seen.has(norm)) {
					seen.add(norm);
					list.push(candidate);
				}
			});
			return list;
		}

		function refreshDropdownCounts() {
			const existingNorms = new Set(currentProductTaxonomies().map(normSlug));
			const groups = cfg.groups || [];
			Array.from(select.options).forEach((opt) => {
				if (opt.value === '') {
					return;
				}
				const idx = parseInt(opt.value, 10);
				const group = groups[idx];
				if (!group) {
					return;
				}
				const attrs = Array.isArray(group.attributes) ? group.attributes : [];
				if (!attrs.length) {
					opt.textContent = fmt(i18n.groupOptionEmpty, group.title);
					opt.disabled = true;
					return;
				}
				const remaining = attrs.filter((slug) => !existingNorms.has(normSlug(slug))).length;
				opt.disabled = false;
				if (remaining === 0) {
					opt.textContent = fmt(i18n.groupOptionDone, group.title, attrs.length);
				} else {
					opt.textContent = fmt(i18n.groupOptionFull, group.title, attrs.length, remaining);
				}
			});
		}

		function setBusy(busy) {
			addBtn.disabled = busy;
			const label = addBtn.querySelector('.jaam-btn-label');
			const spin = addBtn.querySelector('.jaam-ag-spinner');
			if (busy) {
				if (!spin) {
					addBtn.prepend(el('span', 'jaam-ag-spinner'));
				}
				if (label) {
					label.textContent = i18n.adding;
				}
			} else {
				if (spin) {
					spin.remove();
				}
				if (label) {
					label.textContent = i18n.addGroupBtn;
				}
			}
		}

		function reindexRows() {
			container.querySelectorAll('.product_attributes .woocommerce_attribute').forEach((row, index) => {
				const pos = row.querySelector('input.attribute_position');
				if (pos) {
					pos.value = String(index);
				}
			});
		}

		function nextRowOffset() {
			let maxIdx = -1;
			container.querySelectorAll('.product_attributes .woocommerce_attribute').forEach((row) => {
				row.querySelectorAll('[name^="attribute_names["], [name^="attribute_position["]').forEach((field) => {
					const m = /^attribute_(?:names|position)\[(\d+)\]/.exec(field.getAttribute('name') || '');
					if (m) {
						maxIdx = Math.max(maxIdx, parseInt(m[1], 10));
					}
				});
			});
			return maxIdx + 1;
		}

		function syncSearchDisabledFromDom() {
			const $search = $('select.wc-attribute-search');
			if (!$search.length) {
				return;
			}
			const active = [];
			container.querySelectorAll('.product_attributes .woocommerce_attribute.taxonomy').forEach((row) => {
				const tax = row.getAttribute('data-taxonomy') || '';
				if (tax && !active.includes(tax)) {
					active.push(tax);
				}
			});
			$search.data('disabled-items', active);
		}

		addBtn.addEventListener('click', async () => {
			const idx = select.value;
			if (idx === '') {
				setStatus(i18n.pickGroupFirst, 'warn');
				select.focus();
				return;
			}
			const existing = currentProductTaxonomies();
			const offset = nextRowOffset();
			const productType = productTypeEl ? productTypeEl.value : 'simple';
			setBusy(true);
			setStatus('', 'success');

			try {
				const body = new URLSearchParams();
				body.set('action', 'jaam_add_attribute_group');
				body.set('nonce', cfg.nonce);
				body.set('group_index', idx);
				body.set('offset', String(offset));
				body.set('product_type', productType);
				body.set('variation', varCheckbox && !varCheckbox.disabled && varCheckbox.checked ? '1' : '0');
				existing.forEach((tax) => body.append('existing[]', tax));

				const res = await fetch(cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString(),
				});
				const json = await res.json();
				if (!res.ok || !json || !json.success) {
					const msg = (json && json.data) || i18n.loadError;
					setStatus(String(msg), 'error');
					return;
				}

				const data = json.data;
				const added = Array.isArray(data.added) ? data.added : [];
				const skipped = Number(data.skipped || 0);
				if (!added.length || !data.html) {
					setStatus(fmt(i18n.allAlreadyAdded, data.groupTitle || ''), 'warn');
					refreshDropdownCounts();
					return;
				}

				const $list = $(container).find('.product_attributes');
				const $newRows = $(data.html).appendTo($list);
				$newRows.filter('.woocommerce_attribute').each(function () {
					const $row = $(this);
					$row.removeClass('closed').addClass('open');
					$row.find('.wc-metabox-content').show();
				});

				// Respect WooCommerce variable-product checkbox visibility.
				const $productType = $('#product-type');
				const isVariable = $productType.length && $productType.val() === 'variable';
				$newRows.find('.enable_variation').toggle(Boolean(isVariable));

				$(document.body).trigger('wc-enhanced-select-init');
				reindexRows();
				syncSearchDisabledFromDom();
				$(document.body).trigger('woocommerce_added_attribute');

				const $saveBtn = $(container).find('button.save_attributes');
				$saveBtn.removeClass('disabled').attr('aria-disabled', 'false').prop('disabled', false);
				if (typeof $.maybe_disable_save_button === 'function') {
					$.maybe_disable_save_button();
				}

				refreshDropdownCounts();
				if (skipped > 0) {
					setStatus(fmt(i18n.addedWithSkipped, added.length, data.groupTitle || '', skipped), 'success');
				} else {
					setStatus(fmt(i18n.addedSummary, added.length, data.groupTitle || ''), 'success');
				}
			} catch (err) {
				setStatus(i18n.loadError, 'error');
			} finally {
				setBusy(false);
			}
		});

		$(document.body).on('woocommerce_added_attribute woocommerce_attributes_saved', () => {
			refreshDropdownCounts();
			syncSearchDisabledFromDom();
		});
		if (productTypeEl) {
			$(productTypeEl).on('change', syncVariationControl);
		}
		$(container).on('click', '.remove_row', () => {
			window.setTimeout(() => {
				refreshDropdownCounts();
				syncSearchDisabledFromDom();
			}, 120);
		});
		syncVariationControl();
		refreshDropdownCounts();
	}

	$(function () {
		if (cfg.mode === 'manager') {
			initManager();
		} else {
			initProductToolbar();
		}
	});
})(jQuery);
