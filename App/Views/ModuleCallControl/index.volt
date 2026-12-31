<div id="call-control">
    <div class="cc-toolbar">
        <h3 class="cc-title">
            {{ t._('module_call_control_LiveCalls') }}
            <span class="cc-count" id="cc-count">0</span>
        </h3>
        <div class="cc-my-phone">
            <label for="cc-my-phone">{{ t._('module_call_control_MyPhone') }}</label>
            <select id="cc-my-phone" class="ui search selection dropdown">
                <option value="">{{ t._('module_call_control_ChoosePhone') }}</option>
            </select>
        </div>
    </div>

    <div class="ui warning message hidden" id="cc-connection" role="alert">
        {{ t._('module_call_control_ConnectionLost') }}
    </div>

    <div class="cc-layout">
        <div class="cc-calls" id="cc-calls">
            <p class="cc-loading">{{ t._('module_call_control_Loading') }}</p>
        </div>

        <aside class="cc-panel">
            <h4>{{ t._('module_call_control_Phones') }}</h4>
            <p class="cc-hint">{{ t._('module_call_control_DragHint') }}</p>
            <div class="ui fluid small input">
                <input type="search" id="cc-filter" autocomplete="off"
                       placeholder="{{ t._('module_call_control_FindPhone') }}"
                       aria-label="{{ t._('module_call_control_FindPhone') }}">
            </div>
            <div class="cc-tiles" id="cc-phones"></div>
            <div id="cc-destinations-section" hidden>
                <h4>{{ t._('module_call_control_Destinations') }}</h4>
                <div class="cc-tiles" id="cc-destinations"></div>
            </div>
        </aside>
    </div>
</div>

<div class="ui tiny modal" id="cc-transfer-modal">
    <div class="header">{{ t._('module_call_control_TransferTitle') }}</div>
    <div class="content">
        <form class="ui form" id="cc-transfer-form">
            <fieldset class="cc-fieldset">
                <legend>{{ t._('module_call_control_WhoMoves') }}</legend>
                <label class="cc-choice"><input type="radio" name="party" value="src"><span></span></label>
                <label class="cc-choice"><input type="radio" name="party" value="dst"><span></span></label>
            </fieldset>
            <div class="field">
                <label for="cc-transfer-number">{{ t._('module_call_control_WhereTo') }}</label>
                <input type="text" id="cc-transfer-number" list="cc-transfer-suggestions" autocomplete="off"
                       placeholder="{{ t._('module_call_control_WhereToHint') }}">
                <datalist id="cc-transfer-suggestions"></datalist>
            </div>
            <p class="cc-effect" id="cc-transfer-effect" aria-live="polite"></p>
            <div class="ui negative message hidden" id="cc-transfer-error" role="alert"></div>
        </form>
    </div>
    <div class="actions">
        <button type="button" class="ui cancel button">{{ t._('module_call_control_Cancel') }}</button>
        <button type="button" class="ui primary button" id="cc-transfer-submit">{{ t._('module_call_control_Transfer') }}</button>
    </div>
</div>
