/* Hotel RMS - JavaFX Stylesheet */

/* Week 9+10: External CSS for UI styling */

.root {
    -fx-font-family: "System";
    font-family: "System";
    -fx-background-color: #f4f7fb;
    background-color: #f4f7fb;
}

.tab-pane .tab-header-area .tab-header-background {
    -fx-background-color: #dbeafe;
    background-color: #dbeafe;
}

.tab-pane .tab {
    -fx-background-color: #e0ecff;
    background-color: #e0ecff;
    -fx-text-fill: #1e293b;
    -fx-padding: 8 16 8 16;
    padding: 8 16 8 16;
}

.tab-pane .tab:selected {
    -fx-background-color: #3b82f6;
    background-color: #3b82f6;
    -fx-text-fill: white;
}

.tab-pane .tab:hover {
    -fx-background-color: #60a5fa;
    background-color: #60a5fa;
    -fx-text-fill: white;
}

.tab-content-area {
    -fx-background-color: #f4f7fb;
    background-color: #f4f7fb;
}

/* TableView */

.table-view {
    -fx-background-color: white;
    background-color: white;
    -fx-border-color: #cbd5e1;
    border-color: #cbd5e1;
    -fx-border-width: 1;
    border-width: 1;
}

.table-view .column-header-background {
    -fx-background-color: #3b82f6;
    background-color: #3b82f6;
}

.table-view .column-header .label {
    -fx-text-fill: white;
    -fx-font-weight: bold;
    font-weight: bold;
}

.table-row-cell {
    -fx-background-color: white;
    background-color: white;
    -fx-text-fill: #1e293b;
    -fx-border-color: #e2e8f0;
    border-color: #e2e8f0;
    -fx-border-width: 0 0 1 0;
    border-width: 0 0 1 0;
}

.table-row-cell:odd {
    -fx-background-color: #f1f5f9;
}

.table-row-cell:selected {
    -fx-background-color: #3b82f6;
    -fx-text-fill: white;
}

.table-row-cell:hover {
    -fx-background-color: #e0ecff;
}

/* ScrollBar */

.scroll-bar:vertical .track,
.scroll-bar:horizontal .track {
    -fx-background-color: #e2e8f0;
}

.scroll-bar:vertical .thumb,
.scroll-bar:horizontal .thumb {
    -fx-background-color: #3b82f6;
    -fx-background-radius: 4;
}

/* ComboBox */

.combo-box {
    -fx-background-color: #e0ecff;
    -fx-text-fill: #1e293b;
}

.combo-box .list-cell {
    -fx-background-color: #e0ecff;
    -fx-text-fill: #1e293b;
}

.combo-box-popup .list-view {
    -fx-background-color: white;
    -fx-border-color: #3b82f6;
}

.combo-box-popup .list-cell:hover {
    -fx-background-color: #dbeafe;
}

/* TextField */

.text-field {
    -fx-background-color: white;
    -fx-text-fill: #1e293b;
    -fx-border-color: #cbd5e1;
    -fx-border-radius: 4;
    -fx-background-radius: 4;
    -fx-prompt-text-fill: #64748b;
}

.text-field:focused {
    -fx-border-color: #3b82f6;
    -fx-border-width: 1.5;
}

/* TitledPane */

.titled-pane > .title {
    -fx-background-color: #3b82f6;
    -fx-text-fill: white;
}

.titled-pane > .title:hover {
    -fx-background-color: #2563eb;
}

.titled-pane > .content {
    -fx-background-color: white;
    -fx-border-color: #cbd5e1;
}

/* ListView */

.list-view {
    -fx-background-color: white;
    background-color: white;
    -fx-border-color: #cbd5e1;
    border-color: #cbd5e1;
}

.list-cell {
    -fx-background-color: white;
    -fx-text-fill: #1e293b;
}

.list-cell:odd {
    -fx-background-color: #f1f5f9;
}

.list-cell:selected {
    -fx-background-color: #3b82f6;
    -fx-text-fill: white;
}

/* CheckBox */

.check-box .mark {
    -fx-background-color: white;
}

.check-box:selected .box {
    -fx-background-color: #22c55e;
    -fx-border-color: #22c55e;
}

/* Separator */

.separator .line {
    -fx-border-color: #cbd5e1;
}