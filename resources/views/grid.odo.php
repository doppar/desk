<section class="dk-grid" data-dk-grid data-total="[[ $total ?? '' ]]" data-sort="[[ $sorted ]]" data-totals="[[ json_encode((object) $chosen) ]]">
    <button type="button" hidden data-dk-trigger ripple:call=""></button>
    #if (!$embedded)
    <header class="dk-heading">
        <div>
            #if ($parentUrl !== null)
                <a class="dk-back" href="[[ $parentUrl ]]">[[! \Doppar\Desk\Support\Icon::svg('arrow-left') !]]<span>[[ $parentTitle ]]</span></a>
            #endif
            <h1>[[ $source->label() ]]</h1>
            #if ($source->description() !== null)
                <p>[[ $source->description() ]]</p>
            #endif
        </div>
        <div class="dk-heading__end">
            #if ($attachUrl !== null)
                <button type="button" class="dk-button" data-dk-attach="[[ $attachUrl ]]" data-ripple-key="attach">[[! \Doppar\Desk\Support\Icon::svg('link') !]]<span>[[ \Doppar\Desk\Support\Words::of('Attach') ]]</span></button>
            #endif
            #if ($canImport)
                <button type="button" class="dk-button dk-button--slim" data-dk-import data-ripple-key="import" aria-label="[[ \Doppar\Desk\Support\Words::of('Import :names', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]">[[! \Doppar\Desk\Support\Icon::svg('upload') !]]<span>[[ \Doppar\Desk\Support\Words::of('Import') ]]</span></button>
            #endif
            #if ($canExport)
                <button type="button" class="dk-button dk-button--slim" data-dk-export data-ripple-key="export" aria-label="[[ \Doppar\Desk\Support\Words::of('Export :names', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]">[[! \Doppar\Desk\Support\Icon::svg('download') !]]<span>[[ \Doppar\Desk\Support\Words::of('Export') ]]</span></button>
            #endif
            #if ($createUrl !== null)
                <a class="dk-button dk-button--main" href="[[ $createUrl ]]" data-dk-new data-ripple-key="new">[[! \Doppar\Desk\Support\Icon::svg('plus') !]]<span>[[ \Doppar\Desk\Support\Words::of('New :name', ['name' => \Doppar\Desk\Support\Words::inside($source->singular())]) ]]</span></a>
            #endif
        </div>
    </header>
    #endif
    <div class="dk-card">
        <div class="dk-bar">
            <nav class="dk-tabs" aria-label="[[ \Doppar\Desk\Support\Words::of('Views') ]]">
                <button type="button" class="dk-tab" data-view="" data-ripple-key="view-all" [[! $view === '' && $filter === '' ? 'aria-current="true"' : '' !]] ripple:call="openView('')"><span>[[ \Doppar\Desk\Support\Words::of('All') ]]</span><b data-view-count></b></button>
                #foreach ($tabs as $name => $tab)
                    <button type="button" class="dk-tab" data-view="[[ $name ]]" data-ripple-key="view-[[ $name ]]" [[! $view === $name ? 'aria-current="true"' : '' !]] ripple:call="openView('[[ $name ]]')"><span>[[ $tab->getLabel() ]]</span><b data-view-count></b></button>
                #endforeach
                #if ($deletedUrl !== null)
                    <a class="dk-tab dk-tab--deleted" href="[[ $deletedUrl ]]" data-ripple-key="deleted">[[! \Doppar\Desk\Support\Icon::svg('trash') !]]<span>[[ \Doppar\Desk\Support\Words::of('Deleted') ]]</span><b data-dk-deleted-count></b></a>
                #endif
            </nav>
            <div class="dk-bar__tools">
                <label class="dk-search" data-dk-box>
                    [[! \Doppar\Desk\Support\Icon::svg('search') !]]
                    <input type="text" data-dk-search placeholder="[[ $searchHint ]]" aria-label="[[ \Doppar\Desk\Support\Words::of('Search :names', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]" role="combobox" aria-expanded="false" aria-autocomplete="list" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" maxlength="500">
                    <button type="button" class="dk-go" data-dk-search-go aria-label="[[ \Doppar\Desk\Support\Words::of('Search') ]]" title="[[ \Doppar\Desk\Support\Words::of('Search') ]]"><kbd>↵</kbd></button>
                    <button type="button" class="dk-query__clear" data-dk-search-clear aria-label="[[ \Doppar\Desk\Support\Words::of('Clear the search') ]]">[[! \Doppar\Desk\Support\Icon::svg('close') !]]</button>
                    <kbd>/</kbd>
                </label>
                <button type="button" class="dk-tool" data-dk-filters aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('filter') !]]<span>[[ \Doppar\Desk\Support\Words::of('Filter') ]]</span><b data-dk-filter-count hidden></b></button>
                <button type="button" class="dk-tool" data-dk-sort aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('order') !]]<span>[[ \Doppar\Desk\Support\Words::of('Sort') ]]</span></button>
                <button type="button" class="dk-tool" data-dk-columns data-shown="[[ implode(',', array_keys($shown)) ]]" aria-haspopup="dialog">[[! \Doppar\Desk\Support\Icon::svg('sliders') !]]<span>[[ \Doppar\Desk\Support\Words::of('Display') ]]</span></button>
                #if ($embedded)
                    #if ($canImport)
                        <button type="button" class="dk-tool" data-dk-import data-ripple-key="import" aria-label="[[ \Doppar\Desk\Support\Words::of('Import :names', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]">[[! \Doppar\Desk\Support\Icon::svg('upload') !]]<span>[[ \Doppar\Desk\Support\Words::of('Import') ]]</span></button>
                    #endif
                    #if ($canExport)
                        <button type="button" class="dk-tool" data-dk-export data-ripple-key="export" aria-label="[[ \Doppar\Desk\Support\Words::of('Export :names', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]">[[! \Doppar\Desk\Support\Icon::svg('download') !]]<span>[[ \Doppar\Desk\Support\Words::of('Export') ]]</span></button>
                    #endif
                #endif
                #if ($embedded && $attachUrl !== null)
                    <button type="button" class="dk-tool" data-dk-attach="[[ $attachUrl ]]" data-ripple-key="attach">[[! \Doppar\Desk\Support\Icon::svg('link') !]]<span>[[ \Doppar\Desk\Support\Words::of('Attach') ]]</span></button>
                #endif
                #if ($embedded && $createUrl !== null)
                    <a class="dk-button dk-button--main dk-button--small" href="[[ $createUrl ]]" aria-label="[[ \Doppar\Desk\Support\Words::of('New :name', ['name' => \Doppar\Desk\Support\Words::inside($source->singular())]) ]]" data-dk-new data-ripple-key="new">[[! \Doppar\Desk\Support\Icon::svg('plus') !]]<span>[[ \Doppar\Desk\Support\Words::of('New :name', ['name' => \Doppar\Desk\Support\Words::inside($source->singular())]) ]]</span></a>
                #endif
            </div>
        </div>
        <div class="dk-rules" data-dk-rules [[! $filter === '' ? 'hidden' : '' !]]>
            <div class="dk-chips" data-dk-chips></div>
            <div class="dk-query[[ $problems === [] ? '' : ' dk-query--wrong' ]]" data-dk-query data-dk-box>
                [[! \Doppar\Desk\Support\Icon::svg('search') !]]
                <div class="dk-query__field">
                    <div class="dk-query__paint" data-dk-paint aria-hidden="true"></div>
                    <input type="text" data-dk-filter ripple:bind.debounce.220="filter" value="[[ $filter ]]" placeholder="[[ \Doppar\Desk\Support\Words::of('Write a filter such as :example', ['example' => $example]) ]]" aria-label="[[ \Doppar\Desk\Support\Words::of('Filter :names', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]" role="combobox" aria-expanded="false" aria-autocomplete="list" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="2000">
                </div>
                <button type="button" class="dk-query__clear" data-dk-clear aria-label="[[ \Doppar\Desk\Support\Words::of('Clear the filter') ]]" title="[[ \Doppar\Desk\Support\Words::of('Clear the filter') ]]">[[! \Doppar\Desk\Support\Icon::svg('close') !]]</button>
            </div>
            <div class="dk-rules__end">
                <button type="button" class="dk-round" data-dk-text aria-label="[[ \Doppar\Desk\Support\Words::of('Write the filter as text') ]]" title="[[ \Doppar\Desk\Support\Words::of('Write the filter as text') ]]">[[! \Doppar\Desk\Support\Icon::svg('code') !]]</button>
                #if ($canSave)
                    <button type="button" class="dk-text-button" data-dk-save data-ripple-key="view-save">[[! \Doppar\Desk\Support\Icon::svg('bookmark') !]]<span>[[ \Doppar\Desk\Support\Words::of('Save as view') ]]</span></button>
                    #endif
                    #if (($tabs[$view] ?? null)?->id() !== null)
                        <button type="button" class="dk-text-button" data-ripple-key="view-remove" ripple:call="deleteView('[[ $view ]]')">[[! \Doppar\Desk\Support\Icon::svg('close') !]]<span>[[ \Doppar\Desk\Support\Words::of('Remove view') ]]</span></button>
                    #endif
                <button type="button" class="dk-text-button dk-text-button--quiet" data-dk-reset>[[ \Doppar\Desk\Support\Words::of('Clear') ]]</button>
            </div>
        </div>
        <div class="dk-problems" role="alert">
            #foreach ($problems as $problem)
                <p>[[ $problem ]]</p>
            #endforeach
        </div>
        <div class="dk-table" tabindex="-1" data-dk-table>
            <table>
                <thead>
                    <tr>
                        #if ($canReorder)
                            <th class="dk-move" data-ripple-key="head-move"><span class="dk-hidden">[[ \Doppar\Desk\Support\Words::of('Order') ]]</span></th>
                        #endif
                        #if ($canSelect)
                            <th class="dk-check" data-ripple-key="head-check"><input type="checkbox" data-dk-all aria-label="[[ \Doppar\Desk\Support\Words::of('Select every row on this page') ]]"></th>
                        #endif
                        #foreach ($shown as $name => $column)
                            <th data-ripple-key="head-[[ $name ]]" data-col="[[ $name ]]" draggable="true" class="dk-align-[[ $column->getAlign() ]]" [[! $column->getWidth() === null ? '' : 'style="width:' . \Doppar\Desk\Support\Text::escape($column->getWidth()) . '"' !]] aria-sort="[[ $sorted === $name ? 'ascending' : ($sorted === '-' . $name ? 'descending' : 'none') ]]">
                                <div class="dk-head">
                                    [[! \Doppar\Desk\Support\Icon::svg($column->icon()) !]]
                                    #if ($column->isSortable())
                                        <button type="button" class="dk-head__name" ripple:call="sortBy('[[ $name ]]')" title="[[ $column->getLabel() ]]"><span>[[ $column->getLabel() ]]</span>[[! $sorted === $name || $sorted === '-' . $name ? \Doppar\Desk\Support\Icon::svg($sorted === $name ? 'arrow-up' : 'arrow-down') : '' !]]</button>
                                    #else
                                        <span class="dk-head__name" title="[[ $column->getLabel() ]]"><span>[[ $column->getLabel() ]]</span></span>
                                    #endif
                                    <button type="button" class="dk-head__menu" data-dk-head="[[ $name ]]" aria-haspopup="dialog" aria-label="[[ \Doppar\Desk\Support\Words::of('Menu of :field', ['field' => $column->getLabel()]) ]]">[[! \Doppar\Desk\Support\Icon::svg('down') !]]</button>
                                </div>
                                <i class="dk-head__grip" data-dk-grip="[[ $name ]]"></i>
                            </th>
                        #endforeach
                        <th class="dk-more" data-ripple-key="head-more"><span class="dk-hidden">[[ \Doppar\Desk\Support\Words::of('Actions') ]]</span></th>
                    </tr>
                </thead>
                <tbody>
                    #foreach ($rows as $row)
                        <tr data-key="[[ $row->getKey() ]]" data-group="[[ $groupOf($row) ]]" data-ripple-key="row-[[ $row->getKey() ]]" [[! (string) $row->getKey() === $record ? 'aria-current="true"' : '' !]]>
                            #if ($canReorder)
                                <td class="dk-move" data-ripple-key="move">
                                    #if ($canMove($row))
                                        <button type="button" class="dk-move__grip" data-dk-move data-title="[[ $source->titleOf($row) ]]" aria-haspopup="dialog" aria-label="[[ \Doppar\Desk\Support\Words::of('Move :title', ['title' => $source->titleOf($row)]) ]]" title="[[ \Doppar\Desk\Support\Words::of('Drag to move the row, or press Alt with an arrow key') ]]">[[! \Doppar\Desk\Support\Icon::svg('grip') !]]</button>
                                    #endif
                                </td>
                            #endif
                            #if ($canSelect)
                                <td class="dk-check" data-ripple-key="check"><input type="checkbox" data-dk-select aria-label="[[ \Doppar\Desk\Support\Words::of('Select :title', ['title' => $source->titleOf($row)]) ]]"></td>
                            #endif
                            #foreach ($shown as $name => $column)
                                <td data-ripple-key="cell-[[ $name ]]" data-col="[[ $name ]]" data-label="[[ $column->getLabel() ]]" class="dk-align-[[ $column->getAlign() ]]">
                                    <div class="dk-cell">[[! $column->html($row) !]]</div>
                                    #if ($canEdit($column, $row))
                                        <button type="button" class="dk-edit" data-dk-edit="[[ $name ]]" data-editor="[[ json_encode($column->editor($row), JSON_UNESCAPED_UNICODE) ]]" aria-label="[[ \Doppar\Desk\Support\Words::of('Change :field', ['field' => $column->getLabel()]) ]]" title="[[ \Doppar\Desk\Support\Words::of('Change') ]]">[[! \Doppar\Desk\Support\Icon::svg('pencil') !]]</button>
                                    #endif
                                </td>
                            #endforeach
                            <td class="dk-more" data-ripple-key="more">
                                <div class="dk-quick">
                                    #if ($editUrl($row) !== null)
                                        <a class="dk-round" href="[[ $editUrl($row) ]]" data-dk-open data-ripple-key="quick-open" aria-label="[[ \Doppar\Desk\Support\Words::of('Edit :title', ['title' => $source->titleOf($row)]) ]]" title="[[ \Doppar\Desk\Support\Words::of('Edit') ]]">[[! \Doppar\Desk\Support\Icon::svg('pencil') !]]</a>
                                    #endif
                                    #foreach (array_slice(array_filter($actionsOf($row), fn($action) => $action->getIcon() !== null), 0, 2) as $action)
                                        <button type="button" class="dk-round[[ $action->isDanger() ? ' dk-round--danger' : '' ]]" data-dk-run="[[ $action->getName() ]]" data-ripple-key="quick-[[ $action->getName() ]]" aria-label="[[ $action->getLabel() ]]" title="[[ $action->getLabel() ]]">[[! \Doppar\Desk\Support\Icon::svg($action->getIcon()) !]]</button>
                                    #endforeach
                                    <button type="button" class="dk-round" data-dk-menu="[[ implode(',', array_map(fn($action) => $action->getName(), $actionsOf($row))) ]]" [[! $hasHistory($row) ? 'data-dk-past' : '' !]] data-dk-copy="[[ $duplicateUrl($row) ]]" aria-label="[[ \Doppar\Desk\Support\Words::of('Actions for :title', ['title' => $source->titleOf($row)]) ]]">[[! \Doppar\Desk\Support\Icon::svg('more') !]]</button>
                                </div>
                            </td>
                        </tr>
                    #endforeach
                </tbody>
                #if ($totals !== [])
                    <tfoot>
                        <tr data-ripple-key="totals" aria-label="[[ \Doppar\Desk\Support\Words::of('Totals of all rows') ]]">
                            #if ($canReorder)
                                <td class="dk-move" data-ripple-key="total-move"></td>
                            #endif
                            #if ($canSelect)
                                <td class="dk-check" data-ripple-key="total-check"></td>
                            #endif
                            #foreach ($shown as $name => $column)
                                <td data-ripple-key="total-[[ $name ]]" data-label="[[ $column->getLabel() ]]" class="dk-align-[[ $column->getAlign() ]][[ isset($totals[$name]) ? '' : ' is-blank' ]]">
                                    #if ($grid->totalsOf($column) !== [])
                                        <button type="button" class="dk-total" data-dk-total="[[ $name ]]" aria-haspopup="dialog" title="[[ isset($totals[$name]) ? \Doppar\Desk\Support\Words::of(':total of all rows that match', ['total' => $totals[$name]['label']]) : \Doppar\Desk\Support\Words::of('Show a total') ]]" aria-label="[[ isset($totals[$name]) ? $column->getLabel() . ', ' . $totals[$name]['label'] : \Doppar\Desk\Support\Words::of('Show a total of :field', ['field' => $column->getLabel()]) ]]">
                                            <small>[[ $totals[$name]['label'] ?? \Doppar\Desk\Support\Words::of('Total') ]]</small>[[! $totals[$name]['html'] ?? \Doppar\Desk\Support\Icon::svg('plus') !]]
                                        </button>
                                    #endif
                                </td>
                            #endforeach
                            <td class="dk-more" data-ripple-key="total-more"></td>
                        </tr>
                    </tfoot>
                #endif
            </table>
            #if ($rows === [])
                <div class="dk-blank" data-ripple-key="blank">
                    [[! \Doppar\Desk\Support\Icon::svg($problems === [] ? 'search' : 'filter') !]]
                    #if ($problems !== [])
                        <h2>[[ \Doppar\Desk\Support\Words::of('This filter needs a small fix') ]]</h2>
                        <p>[[ \Doppar\Desk\Support\Words::of('Nothing is shown until it can be read, so that no action runs on the wrong rows.') ]]</p>
                    #elseif ($filter !== '')
                        <h2>[[ \Doppar\Desk\Support\Words::of('No :names match this filter', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]</h2>
                        <p>[[ \Doppar\Desk\Support\Words::of('Remove a part of it, or start again.') ]]</p>
                        #if ($words !== '')
                            <button type="button" class="dk-button dk-button--main" data-dk-about="[[ $words ]]">[[! \Doppar\Desk\Support\Icon::svg('idea') !]][[ \Doppar\Desk\Support\Words::of('Find by meaning') ]]</button>
                        #endif
                        <button type="button" class="dk-button" ripple:call="openView('')">[[ \Doppar\Desk\Support\Words::of('Clear the filter') ]]</button>
                    #else
                        <h2>[[ $grid->getEmptyText() ?? \Doppar\Desk\Support\Words::of('There are no :names yet', ['names' => \Doppar\Desk\Support\Words::inside($source->label())]) ]]</h2>
                    #endif
                </div>
            #endif
        </div>
        #if ($note !== null)
            <p class="dk-cut" role="status" data-ripple-key="note">[[! \Doppar\Desk\Support\Icon::svg('search') !]][[ $note ]]</p>
        #endif
        <footer class="dk-footer">
            <button type="button" class="dk-round" data-dk-keys aria-label="[[ \Doppar\Desk\Support\Words::of('Keyboard shortcuts') ]]" title="[[ \Doppar\Desk\Support\Words::of('Keyboard shortcuts') ]]">[[! \Doppar\Desk\Support\Icon::svg('keyboard') !]]</button>
            <span class="dk-range">
                #if ($rows !== [])
                    <b>[[ \Doppar\Desk\Support\Words::number($first) ]]–[[ \Doppar\Desk\Support\Words::number($last) ]]</b> [[ $total === null ? '' : \Doppar\Desk\Support\Words::of('of :count', ['count' => \Doppar\Desk\Support\Words::number($total)]) ]]
                #endif
            </span>
            <label class="dk-size">[[ \Doppar\Desk\Support\Words::of('Rows') ]]
                <select data-dk-size aria-label="[[ \Doppar\Desk\Support\Words::of('Rows per page') ]]">
                    #foreach ($grid->getPageSizes() as $option)
                        <option value="[[ $option ]]" [[! $option === $size ? 'selected' : '' !]]>[[ $option ]]</option>
                    #endforeach
                </select>
            </label>
            <nav class="dk-pages" aria-label="[[ \Doppar\Desk\Support\Words::of('Pages') ]]">
                <button type="button" class="dk-page" data-ripple-key="page-previous" ripple:call="goTo([[ $page - 1 ]])" [[! $page <= 1 ? 'disabled' : '' !]] data-dk-previous aria-label="[[ \Doppar\Desk\Support\Words::of('Previous page') ]]">[[! \Doppar\Desk\Support\Icon::svg('left') !]]</button>
                #if ($steps === [])
                    <span data-ripple-key="page-now">[[ \Doppar\Desk\Support\Words::of('Page :number', ['number' => \Doppar\Desk\Support\Words::number($page)]) ]]</span>
                #endif
                #foreach ($steps as $place => $step)
                    #if ($step === null)
                        <span data-ripple-key="gap-[[ $place ]]">…</span>
                    #else
                        <button type="button" class="dk-page" data-ripple-key="page-[[ $step ]]" ripple:call="goTo([[ $step ]])" [[! $step === $page ? 'aria-current="page"' : '' !]]>[[ \Doppar\Desk\Support\Words::number($step) ]]</button>
                    #endif
                #endforeach
                <button type="button" class="dk-page" data-ripple-key="page-next" ripple:call="goTo([[ $page + 1 ]])" [[! $hasMore ? '' : 'disabled' !]] data-dk-next aria-label="[[ \Doppar\Desk\Support\Words::of('Next page') ]]">[[! \Doppar\Desk\Support\Icon::svg('right') !]]</button>
            </nav>
        </footer>
    </div>
    <div class="dk-selection" data-dk-selection hidden>
        <span data-dk-selected></span>
        <button type="button" class="dk-text-button" data-dk-everything hidden></button>
        <div class="dk-selection__actions">
            #if ($canExport)
                <button type="button" class="dk-button" data-dk-export>[[! \Doppar\Desk\Support\Icon::svg('download') !]]<span>[[ \Doppar\Desk\Support\Words::of('Export') ]]</span></button>
            #endif
            #foreach ($selectable as $action)
                <button type="button" class="dk-button[[ $action->isDanger() ? ' dk-button--danger' : '' ]]" data-dk-run="[[ $action->getName() ]]">[[! $action->getIcon() === null ? '' : \Doppar\Desk\Support\Icon::svg($action->getIcon()) !]]<span>[[ $action->getLabel() ]]</span></button>
            #endforeach
        </div>
        <button type="button" class="dk-button dk-button--icon dk-button--plain" data-dk-unselect aria-label="[[ \Doppar\Desk\Support\Words::of('Clear the selection') ]]">[[! \Doppar\Desk\Support\Icon::svg('close') !]]</button>
    </div>
    <aside class="dk-panel" [[! $opened === null ? 'hidden' : '' !]] data-dk-panel aria-label="[[ \Doppar\Desk\Support\Words::of('Details') ]]">
        #if ($opened !== null)
            <header class="dk-panel__head">
                <div>
                    <small>[[ $source->singular() ]]</small>
                    <h2>[[ $source->titleOf($opened) ]]</h2>
                </div>
                <div class="dk-panel__tools">
                    <button type="button" class="dk-round" ripple:call="step(-1)" data-ripple-key="step-back" [[! $isFirst ? 'disabled' : '' !]] aria-label="[[ \Doppar\Desk\Support\Words::of('Previous row') ]]" title="[[ \Doppar\Desk\Support\Words::of('Previous row') ]]">[[! \Doppar\Desk\Support\Icon::svg('up') !]]</button>
                    <button type="button" class="dk-round" ripple:call="step(1)" data-ripple-key="step-on" [[! $isLast ? 'disabled' : '' !]] aria-label="[[ \Doppar\Desk\Support\Words::of('Next row') ]]" title="[[ \Doppar\Desk\Support\Words::of('Next row') ]]">[[! \Doppar\Desk\Support\Icon::svg('down') !]]</button>
                    <a class="dk-round" href="[[ $openedUrl ]]" data-ripple-key="whole" aria-label="[[ \Doppar\Desk\Support\Words::of('Open on a page of its own') ]]" title="[[ \Doppar\Desk\Support\Words::of('Open on a page of its own') ]]">[[! \Doppar\Desk\Support\Icon::svg('expand') !]]</a>
                    <button type="button" class="dk-round" ripple:call="close" data-dk-close aria-label="[[ \Doppar\Desk\Support\Words::of('Close') ]]">[[! \Doppar\Desk\Support\Icon::svg('close') !]]</button>
                </div>
            </header>
            <div class="dk-panel__body" tabindex="-1" data-key="[[ $opened->getKey() ]]" data-ripple-key="panel-[[ $opened->getKey() ]]">
                #foreach ($faces as $part => $face)
                    #if ($face['label'] !== '')
                        <h3 class="dk-panel__part" data-ripple-key="part-[[ $part ]]">[[ $face['label'] ]]</h3>
                    #endif
                    #foreach ($face['blocks'] as $index => $block)
                        <section data-ripple-key="block-[[ $part ]]-[[ $index ]]">
                            #if ($block['title'] !== '' && ($part > 0 || count($face['blocks']) + count($faces) > 2))
                                <h4>[[ $block['title'] ]]</h4>
                            #endif
                            <dl>
                                #foreach ($block['entries'] as $entry)
                                    <div class="[[ $entry['isWide'] ? 'is-wide' : '' ]]" data-ripple-key="detail-[[ $entry['name'] ]]">
                                        <dt>[[ $entry['label'] ]]</dt>
                                        <dd>
                                            <div class="dk-cell">[[! $entry['html'] !]]</div>
                                            #if (isset($grid->getDetails()[$entry['name']]) && $canEdit($grid->getDetails()[$entry['name']], $opened))
                                                <button type="button" class="dk-edit" data-dk-edit="[[ $entry['name'] ]]" data-editor="[[ json_encode($grid->getDetails()[$entry['name']]->editor($opened), JSON_UNESCAPED_UNICODE) ]]" aria-label="[[ \Doppar\Desk\Support\Words::of('Change :field', ['field' => $entry['label']]) ]]" title="[[ \Doppar\Desk\Support\Words::of('Change') ]]">[[! \Doppar\Desk\Support\Icon::svg('pencil') !]]</button>
                                            #endif
                                        </dd>
                                    </div>
                                #endforeach
                            </dl>
                        </section>
                    #endforeach
                #endforeach
            </div>
            <footer class="dk-panel__foot" data-key="[[ $opened->getKey() ]]">
                #if ($editUrl($opened) !== null)
                    <a class="dk-button dk-button--main" href="[[ $editUrl($opened) ]]" data-dk-open data-ripple-key="run-open">[[! \Doppar\Desk\Support\Icon::svg('pencil') !]]<span>[[ \Doppar\Desk\Support\Words::of('Edit') ]]</span></a>
                #endif
                #if ($duplicateUrl($opened) !== null)
                    <a class="dk-button" href="[[ $duplicateUrl($opened) ]]" data-dk-twin data-ripple-key="run-copy">[[! \Doppar\Desk\Support\Icon::svg('copy') !]]<span>[[ \Doppar\Desk\Support\Words::of('Duplicate') ]]</span></a>
                #endif
                #if ($hasHistory($opened))
                    <button type="button" class="dk-button" data-dk-timeline data-ripple-key="run-history">[[! \Doppar\Desk\Support\Icon::svg('clock') !]]<span>[[ \Doppar\Desk\Support\Words::of('History') ]]</span></button>
                #endif
                #foreach ($actionsOf($opened) as $action)
                    <button type="button" class="dk-button[[ $action->isDanger() ? ' dk-button--danger' : '' ]]" data-dk-run="[[ $action->getName() ]]" data-ripple-key="run-[[ $action->getName() ]]">[[! $action->getIcon() === null ? '' : \Doppar\Desk\Support\Icon::svg($action->getIcon()) !]]<span>[[ $action->getLabel() ]]</span></button>
                #endforeach
            </footer>
        #endif
    </aside>
</section>
