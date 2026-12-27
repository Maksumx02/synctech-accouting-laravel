@extends('layouts.app')

@section('title', 'Desain Formulir (Drag & Drop)')
@section('subtitle', 'Tata letak faktur & tanda terima ala Accurate — geser bebas (X/Y) & ubah ukuran (W/H) dalam milimeter')

@section('content')
<div x-data="{
    docType: @js($docType),
    templates: @js($templates),
    tpl: @js($activeTemplate),
    company: @js($company),
    logoUrl: @js(!empty($company['logo_path']) ? asset($company['logo_path']) : ''),
    qrisUrl: @js(!empty($company['qris_image_path']) ? asset($company['qris_image_path']) : ''),
    qrSampleUrl: @js(route('qr.svg', ['code' => 'SYNCTECH-QR'])),
    panel: 'elements',
    selectedBand: null,
    selectedId: null,
    snapGrid: true,
    zoom: 1,
    saving: false,
    toast: '',
    toastErr: false,
    dragState: null,

    get pxPerMm() {
        const s = String(this.tpl.paper_size || 'A5');
        let base = 3.5;
        if (s === '80mm') base = 4.2;
        else if (s === 'A6') base = 4.0;
        else if (s === 'A4') base = 2.6;
        return base * this.zoom;
    },
    get paperW() {
        const s = String(this.tpl.paper_size || 'A5');
        if (s === '80mm') return 80;
        if (s === '1_3_A4') return this.tpl.orientation === 'landscape' ? 210 : 99;
        if (s === 'A6') return this.tpl.orientation === 'landscape' ? 148 : 105;
        if (s === 'A4') return this.tpl.orientation === 'landscape' ? 297 : 210;
        return this.tpl.orientation === 'landscape' ? 210 : 148;
    },
    get contentW() {
        return Math.max(40, this.paperW - Number(this.tpl.margin_mm || 0) * 2);
    },
    get selectedEl() {
        if (!this.selectedBand || !this.selectedId) return null;
        const list = this.selectedBand === 'header' ? this.tpl.header_elements : this.tpl.footer_elements;
        return list.find(e => e.id === this.selectedId) || null;
    },
    get gridBgStyle() {
        if (!this.tpl.show_grid) return '';
        const step = 5 * this.pxPerMm;
        return `background-image: linear-gradient(to right, rgba(148,163,184,0.18) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,0.18) 1px, transparent 1px); background-size: ${step}px ${step}px;`;
    },
    selectEl(band, el) {
        this.selectedBand = band;
        this.selectedId = el.id;
        this.panel = 'props';
    },
    snap(v) {
        return this.snapGrid ? Math.round(v / 2) * 2 : Math.round(v * 2) / 2;
    },
    startDrag(e, band, el) {
        this.selectEl(band, el);
        this.dragState = {
            mode: 'drag',
            band,
            el,
            startX: e.clientX,
            startY: e.clientY,
            origX: Number(el.x || 0),
            origY: Number(el.y || 0),
            origW: Number(el.w || 20),
            origH: Number(el.h || 10),
        };
    },
    startResize(e, band, el) {
        this.selectEl(band, el);
        this.dragState = {
            mode: 'resize',
            band,
            el,
            startX: e.clientX,
            startY: e.clientY,
            origX: Number(el.x || 0),
            origY: Number(el.y || 0),
            origW: Number(el.w || 20),
            origH: Number(el.h || 10),
        };
    },
    onPointerMove(e) {
        if (!this.dragState) return;
        const st = this.dragState;
        const bandH = Number(st.band === 'header' ? this.tpl.header_height_mm : this.tpl.footer_height_mm);
        const dx = (e.clientX - st.startX) / this.pxPerMm;
        const dy = (e.clientY - st.startY) / this.pxPerMm;
        if (st.mode === 'drag') {
            const nx = this.snap(st.origX + dx);
            const ny = this.snap(st.origY + dy);
            st.el.x = Math.max(0, Math.min(this.contentW - Number(st.el.w || 8), nx));
            st.el.y = Math.max(0, Math.min(bandH - Number(st.el.h || 4), ny));
        } else {
            const nw = this.snap(st.origW + dx);
            const nh = this.snap(st.origH + dy);
            st.el.w = Math.max(8, Math.min(this.contentW - Number(st.el.x || 0), nw));
            st.el.h = Math.max(4, Math.min(bandH - Number(st.el.y || 0), nh));
        }
    },
    onPointerUp() {
        this.dragState = null;
    },
    addText(band) {
        const list = band === 'header' ? this.tpl.header_elements : this.tpl.footer_elements;
        const id = 'txt_' + Date.now();
        const el = {
            id,
            type: 'custom_text',
            label: 'Teks Baru',
            x: 2,
            y: 2,
            w: 44,
            h: 8,
            font_size: 8.5,
            bold: false,
            align: 'left',
            visible: true,
        };
        list.push(el);
        this.selectEl(band, el);
    },
    removeSelectedEl() {
        if (!this.selectedEl || this.selectedEl.type !== 'custom_text') return;
        const key = this.selectedBand === 'header' ? 'header_elements' : 'footer_elements';
        this.tpl[key] = this.tpl[key].filter(e => e.id !== this.selectedId);
        this.selectedId = null;
        this.selectedBand = null;
        this.panel = 'elements';
    },
    moveCol(idx, dir) {
        const next = idx + dir;
        if (next < 0 || next >= this.tpl.table_columns.length) return;
        const arr = [...this.tpl.table_columns];
        [arr[idx], arr[next]] = [arr[next], arr[idx]];
        this.tpl.table_columns = arr;
    },
    get ts() {
        if (!this.tpl.table_style) {
            this.tpl.table_style = {
                header_bg: 'transparent',
                header_text_color: '#111827',
                header_bold: false,
                header_border_top: false,
                header_border_bottom: true,
                outer_border: false,
                row_border: false,
                col_border_mode: 'none',
                border_color: '#111827',
                border_width_pt: 0.6,
                font_size: 8.5,
                padding_y: 3,
                min_body_height_mm: 0,
            };
        }
        return this.tpl.table_style;
    },
    get hdrBgPreset() {
        const bg = String(this.ts.header_bg || 'transparent').toLowerCase();
        if (bg === 'transparent') return 'transparent';
        if (bg === '#f1f5f9') return '#f1f5f9';
        if (bg === 'accent') return 'accent';
        return 'custom';
    },
    get isModern() {
        return String(this.tpl.style_variant || '') === 'modern';
    },
    resolvedHeaderBg() {
        const bg = String(this.ts.header_bg || 'transparent');
        if (bg.toLowerCase() === 'accent') return this.tpl.accent_color || '#1e40af';
        return bg;
    },
    setHdrBgPreset(val) {
        if (val === 'transparent') {
            this.ts.header_bg = 'transparent';
            this.ts.header_text_color = '#111827';
        } else if (val === '#f1f5f9') {
            this.ts.header_bg = '#f1f5f9';
            this.ts.header_text_color = '#111827';
        } else if (val === 'accent') {
            this.ts.header_bg = 'accent';
            this.ts.header_text_color = '#ffffff';
        } else if (this.ts.header_bg === 'transparent' || this.ts.header_bg === 'accent') {
            this.ts.header_bg = '#1e40af';
            this.ts.header_text_color = '#ffffff';
        }
    },
    applyTablePreset(preset) {
        if (preset === 'polos') {
            Object.assign(this.ts, {
                header_bg: 'transparent',
                header_text_color: '#111827',
                header_bold: false,
                header_border_top: false,
                header_border_bottom: true,
                outer_border: false,
                row_border: false,
                col_border_mode: 'none',
                border_color: '#111827',
                border_width_pt: 0.6,
            });
        } else if (preset === 'kotak') {
            Object.assign(this.ts, {
                header_bg: '#f1f5f9',
                header_text_color: '#111827',
                header_bold: true,
                header_border_top: true,
                header_border_bottom: true,
                outer_border: true,
                row_border: true,
                col_border_mode: 'all',
                border_color: '#111827',
                border_width_pt: 0.6,
            });
        } else if (preset === 'warna') {
            Object.assign(this.ts, {
                header_bg: 'accent',
                header_text_color: '#ffffff',
                header_bold: true,
                header_border_top: false,
                header_border_bottom: true,
                outer_border: false,
                row_border: true,
                col_border_mode: 'none',
                border_color: '#cbd5e1',
                border_width_pt: 0.5,
            });
        }
    },
    hasColRightBorder(col, idx, list) {
        if (idx >= list.length - 1) return false;
        if (this.ts.col_border_mode === 'all') return true;
        if (this.ts.col_border_mode === 'custom') return Boolean(col.border_right);
        return false;
    },
    previewBorderCss() {
        const w = Math.max(0.5, Number(this.ts.border_width_pt || 0.6) * 1.33);
        const bc = String(this.ts.border_color || '#111827').toLowerCase() === 'accent'
            ? (this.tpl.accent_color || '#1e40af')
            : (this.ts.border_color || '#111827');
        return `${w}px solid ${bc}`;
    },
    previewTableStyle() {
        const b = this.previewBorderCss();
        return `border: ${this.ts.outer_border ? b : 'none'}; font-size: ${Math.max(7, Number(this.ts.font_size || 8.5) * this.zoom)}px;`;
    },
    previewThStyle(col, idx, list) {
        const b = this.previewBorderCss();
        const py = Math.max(1, Number(this.ts.padding_y || 3));
        return [
            `width:${col.width_pct}%`,
            `text-align:${col.align}`,
            `background:${this.resolvedHeaderBg()}`,
            `color:${this.ts.header_text_color || '#111827'}`,
            `font-weight:${this.ts.header_bold ? '700' : '400'}`,
            `padding:${py}px 5px`,
            `border-top:${this.ts.header_border_top ? b : 'none'}`,
            `border-bottom:${this.ts.header_border_bottom ? b : 'none'}`,
            `border-right:${this.hasColRightBorder(col, idx, list) ? b : 'none'}`,
        ].join(';');
    },
    previewTdStyle(col, idx, list) {
        const b = this.previewBorderCss();
        const py = Math.max(1, Number(this.ts.padding_y || 3));
        return [
            `text-align:${col.align}`,
            `padding:${py}px 5px`,
            `border-bottom:${this.ts.row_border ? b : 'none'}`,
            `border-right:${this.hasColRightBorder(col, idx, list) ? b : 'none'}`,
        ].join(';');
    },
    duplicateTemplate() {
        const copy = JSON.parse(JSON.stringify(this.tpl));
        copy.id = this.docType + '-' + Date.now().toString(36);
        copy.name = this.tpl.name + ' (Salinan)';
        copy.is_default = false;
        this.tpl = copy;
        this.toast = 'Salinan siap diubah. Klik Simpan Template untuk menyimpan.';
        this.toastErr = false;
    },
    switchTemplate(id) {
        window.location.href = '{{ route('settings.form-designer') }}?doc=' + encodeURIComponent(this.docType) + '&template_id=' + encodeURIComponent(id);
    },
    async saveTemplate() {
        this.saving = true;
        this.toast = '';
        this.toastErr = false;
        try {
            const res = await fetch('{{ route('settings.form-designer.save') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify(this.tpl),
            });
            const data = await res.json();
            if (!res.ok) {
                this.toastErr = true;
                this.toast = data.message || 'Gagal menyimpan template.';
                return;
            }
            this.tpl = data.template;
            this.templates = data.templates;
            this.toast = data.message || 'Template tersimpan.';
        } catch (e) {
            this.toastErr = true;
            this.toast = 'Terjadi kesalahan jaringan saat menyimpan.';
        } finally {
            this.saving = false;
        }
    }
}"
@pointermove.window="onPointerMove($event)"
@pointerup.window="onPointerUp()"
class="space-y-4 text-xs">

    {{-- Top Bar --}}
    <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-xs flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('settings.index') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-2.5 py-1.5 font-semibold text-slate-700">← Pengaturan</a>
            <div class="inline-flex rounded-lg bg-slate-200 p-0.5 font-semibold">
                <a href="{{ route('settings.form-designer', ['doc' => 'sales_invoice']) }}"
                   class="rounded px-3 py-1 {{ $docType === 'sales_invoice' ? 'bg-white shadow text-slate-900' : 'text-slate-600' }}">Faktur Penjualan</a>
                <a href="{{ route('settings.form-designer', ['doc' => 'service_receipt']) }}"
                   class="rounded px-3 py-1 {{ $docType === 'service_receipt' ? 'bg-white shadow text-slate-900' : 'text-slate-600' }}">Tanda Terima Servis</a>
            </div>
            <select @change="switchTemplate($event.target.value)" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-medium">
                <template x-for="t in templates" :key="t.id">
                    <option :value="t.id" :selected="t.id === tpl.id" x-text="t.name + (t.is_default ? ' [Default]' : '')"></option>
                </template>
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="duplicateTemplate()" class="cursor-pointer rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-2.5 py-1.5 font-semibold text-slate-700">+ Duplikat</button>
            <form method="POST" action="{{ route('settings.form-designer.reset') }}" class="inline" onsubmit="return confirm('Reset semua template dokumen ini ke default?')">
                @csrf
                <input type="hidden" name="doc_type" :value="docType">
                <button type="submit" class="cursor-pointer rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 px-2.5 py-1.5 font-semibold text-amber-800">Reset Default</button>
            </form>
            <template x-if="templates.length > 1">
                <form method="POST" :action="'{{ url('/pengaturan/desain-formulir') }}/' + encodeURIComponent(tpl.id)" class="inline" onsubmit="return confirm('Hapus template ini?')">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="doc_type" :value="docType">
                    <button type="submit" class="cursor-pointer rounded-lg border border-rose-300 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 font-semibold text-rose-700">Hapus</button>
                </form>
            </template>
            <a :href="'{{ route('settings.form-designer.preview-pdf') }}?doc=' + encodeURIComponent(docType) + '&template_id=' + encodeURIComponent(tpl.id)" target="_blank"
               class="rounded-lg bg-slate-800 hover:bg-slate-900 px-3 py-1.5 font-semibold text-white">Preview PDF Asli</a>
            <button type="button" @click="saveTemplate()" :disabled="saving"
                    class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-1.5 font-semibold text-white disabled:opacity-50"
                    x-text="saving ? 'Menyimpan...' : 'Simpan Template'"></button>
        </div>
    </div>

    <div x-show="toast" style="display:none;" :class="toastErr ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'"
         class="rounded-xl border px-4 py-2 font-semibold" x-text="toast"></div>

    {{-- Workspace 2 Kolom: Inspector Kiri + Kanvas Kertas Kanan --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-12 items-start">
        {{-- Panel Kiri --}}
        <div class="xl:col-span-4 rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
            <div class="grid grid-cols-4 border-b border-slate-200 bg-slate-50 font-semibold text-[11px]">
                <button type="button" @click="panel='page'" :class="panel==='page' ? 'bg-white text-brand-700 border-b-2 border-brand-600' : 'text-slate-600'" class="cursor-pointer py-2.5">Halaman</button>
                <button type="button" @click="panel='elements'" :class="panel==='elements' ? 'bg-white text-brand-700 border-b-2 border-brand-600' : 'text-slate-600'" class="cursor-pointer py-2.5">Elemen</button>
                <button type="button" @click="panel='columns'" :class="panel==='columns' ? 'bg-white text-brand-700 border-b-2 border-brand-600' : 'text-slate-600'" class="cursor-pointer py-2.5">Tabel</button>
                <button type="button" @click="panel='props'" :class="panel==='props' ? 'bg-white text-brand-700 border-b-2 border-brand-600' : 'text-slate-600'" class="cursor-pointer py-2.5">Properti</button>
            </div>

            <div class="p-4 max-h-[72vh] overflow-y-auto space-y-3">
                {{-- Tab Halaman --}}
                <div x-show="panel==='page'" class="space-y-3">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Nama Template</label>
                        <input type="text" x-model="tpl.name" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" x-model="tpl.is_default"> Jadikan template default untuk dokumen ini
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="mb-1 block font-semibold">Ukuran Kertas</label>
                            <select x-model="tpl.paper_size" class="w-full rounded border border-slate-300 px-2 py-1.5">
                                <option value="A5">A5 (210×148 mm)</option>
                                <option value="1_3_A4">1/3 A4 (210×99 mm)</option>
                                <option value="A6">A6 (148×105 mm)</option>
                                <option value="A4">A4 (297×210 mm)</option>
                                <option value="80mm">Thermal 80mm</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold">Orientasi</label>
                            <select x-model="tpl.orientation" class="w-full rounded border border-slate-300 px-2 py-1.5">
                                <option value="landscape">Landscape</option>
                                <option value="portrait">Portrait</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="mb-1 block font-semibold">Margin (mm)</label>
                            <input type="number" x-model.number="tpl.margin_mm" min="2" max="25" class="w-full rounded border border-slate-300 px-2 py-1.5">
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold">T. Header</label>
                            <input type="number" x-model.number="tpl.header_height_mm" min="15" max="100" class="w-full rounded border border-slate-300 px-2 py-1.5">
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold">T. Footer</label>
                            <input type="number" x-model.number="tpl.footer_height_mm" min="15" max="100" class="w-full rounded border border-slate-300 px-2 py-1.5">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="mb-1 block font-semibold">Gaya Desain</label>
                            <select x-model="tpl.style_variant" class="w-full rounded border border-slate-300 px-2 py-1.5">
                                <option value="accurate">Accurate Klasik</option>
                                <option value="modern">Modern Berwarna</option>
                                <option value="thermal">Thermal 80mm</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold">Font Dasar (px)</label>
                            <input type="number" x-model.number="tpl.base_font_px" min="6" max="14" step="0.5" class="w-full rounded border border-slate-300 px-2 py-1.5">
                        </div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-2.5 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="font-semibold text-slate-700">Warna Aksen</label>
                            <span class="font-mono text-[10px] text-slate-500" x-text="tpl.accent_color"></span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <template x-for="c in ['#1e40af', '#0f766e', '#111827', '#b91c1c', '#6d28d9', '#c2410c']" :key="c">
                                <button type="button" @click="tpl.accent_color = c"
                                        :style="`background:${c}`"
                                        :class="tpl.accent_color === c ? 'ring-2 ring-offset-1 ring-slate-900' : ''"
                                        class="h-6 w-6 cursor-pointer rounded-full border border-white shadow-xs"></button>
                            </template>
                            <input type="color" x-model="tpl.accent_color" class="h-6 w-9 rounded border border-slate-300 p-0.5 cursor-pointer ml-auto" title="Pilih warna bebas">
                        </div>
                        <button type="button" @click="setHdrBgPreset('accent')" class="w-full cursor-pointer rounded border border-slate-300 bg-white hover:bg-slate-100 py-1 text-[10px] font-semibold text-slate-700">
                            Terapkan Warna Aksen ke Header Tabel
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                        <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="tpl.show_grid"> Tampilkan Grid</label>
                        <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="snapGrid"> Snap 2mm</label>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">Zoom Kanvas: <span x-text="Math.round(zoom*100) + '%'"></span></label>
                        <div class="flex gap-1">
                            <button type="button" @click="zoom=0.75" class="cursor-pointer rounded border px-2.5 py-1" :class="zoom===0.75 ? 'bg-slate-900 text-white' : 'bg-white'">75%</button>
                            <button type="button" @click="zoom=1" class="cursor-pointer rounded border px-2.5 py-1" :class="zoom===1 ? 'bg-slate-900 text-white' : 'bg-white'">100%</button>
                            <button type="button" @click="zoom=1.25" class="cursor-pointer rounded border px-2.5 py-1" :class="zoom===1.25 ? 'bg-slate-900 text-white' : 'bg-white'">125%</button>
                        </div>
                    </div>
                </div>

                {{-- Tab Elemen --}}
                <div x-show="panel==='elements'" class="space-y-3">
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="font-bold text-slate-800">Elemen Header</span>
                            <button type="button" @click="addText('header')" class="cursor-pointer rounded bg-brand-50 border border-brand-200 px-2 py-0.5 text-[10px] font-semibold text-brand-700">+ Teks</button>
                        </div>
                        <div class="space-y-1">
                            <template x-for="el in tpl.header_elements" :key="el.id">
                                <div class="flex items-center justify-between gap-2 rounded border px-2 py-1" :class="selectedId===el.id ? 'border-brand-500 bg-brand-50' : 'border-slate-200'">
                                    <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0">
                                        <input type="checkbox" x-model="el.visible">
                                        <span class="truncate" x-text="el.label"></span>
                                    </label>
                                    <button type="button" @click="selectEl('header', el)" class="cursor-pointer text-[10px] font-semibold text-brand-600">Edit</button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="border-t border-slate-100 pt-3">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="font-bold text-slate-800">Elemen Footer</span>
                            <button type="button" @click="addText('footer')" class="cursor-pointer rounded bg-brand-50 border border-brand-200 px-2 py-0.5 text-[10px] font-semibold text-brand-700">+ Teks</button>
                        </div>
                        <div class="space-y-1">
                            <template x-for="el in tpl.footer_elements" :key="el.id">
                                <div class="flex items-center justify-between gap-2 rounded border px-2 py-1" :class="selectedId===el.id ? 'border-brand-500 bg-brand-50' : 'border-slate-200'">
                                    <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0">
                                        <input type="checkbox" x-model="el.visible">
                                        <span class="truncate" x-text="el.label"></span>
                                    </label>
                                    <button type="button" @click="selectEl('footer', el)" class="cursor-pointer text-[10px] font-semibold text-brand-600">Edit</button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Tab Kolom & Gaya Tabel --}}
                <div x-show="panel==='columns'" class="space-y-3">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-2.5 space-y-2.5">
                        <div class="font-bold text-slate-800">Gaya & Garis Tabel</div>
                        <div class="grid grid-cols-3 gap-1">
                            <button type="button" @click="applyTablePreset('polos')" class="cursor-pointer rounded border border-slate-300 bg-white hover:bg-slate-100 px-1.5 py-1 text-[10px] font-semibold">Polos Accurate</button>
                            <button type="button" @click="applyTablePreset('kotak')" class="cursor-pointer rounded border border-slate-300 bg-white hover:bg-slate-100 px-1.5 py-1 text-[10px] font-semibold">Kotak Penuh</button>
                            <button type="button" @click="applyTablePreset('warna')" class="cursor-pointer rounded border border-slate-300 bg-white hover:bg-slate-100 px-1.5 py-1 text-[10px] font-semibold">Header Warna</button>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="mb-0.5 block font-semibold text-slate-700">Bg Header</label>
                                <select :value="hdrBgPreset" @change="setHdrBgPreset($event.target.value)" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option value="transparent">Transparan</option>
                                    <option value="#f1f5f9">Abu Muda</option>
                                    <option value="accent">Warna Aksen</option>
                                    <option value="custom">Kustom</option>
                                </select>
                            </div>
                            <div x-show="hdrBgPreset === 'custom'">
                                <label class="mb-0.5 block font-semibold text-slate-700">Pilih Bg</label>
                                <input type="color" x-model="ts.header_bg" class="h-7 w-full rounded border border-slate-300 p-0.5 cursor-pointer">
                            </div>
                            <div>
                                <label class="mb-0.5 block font-semibold text-slate-700">Teks Header</label>
                                <input type="color" x-model="ts.header_text_color" class="h-7 w-full rounded border border-slate-300 p-0.5 cursor-pointer">
                            </div>
                            <label class="flex items-center gap-1.5 pt-4 cursor-pointer">
                                <input type="checkbox" x-model="ts.header_bold"> Header Tebal
                            </label>
                        </div>

                        <div class="grid grid-cols-2 gap-x-2 gap-y-1.5 pt-1 border-t border-slate-200">
                            <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="ts.header_border_bottom"> Garis Bawah Header</label>
                            <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="ts.header_border_top"> Garis Atas Header</label>
                            <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="ts.outer_border"> Bingkai Luar Tabel</label>
                            <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="ts.row_border"> Garis Antar Baris</label>
                        </div>

                        <div>
                            <label class="mb-0.5 block font-semibold text-slate-700">Garis Vertikal Kolom</label>
                            <select x-model="ts.col_border_mode" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                <option value="none">Tanpa Garis Vertikal</option>
                                <option value="all">Semua Kolom</option>
                                <option value="custom">Pilih Per Kolom</option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="mb-0.5 block font-semibold text-slate-700">Warna Garis</label>
                                <input type="color" x-model="ts.border_color" class="h-7 w-full rounded border border-slate-300 p-0.5 cursor-pointer">
                            </div>
                            <div>
                                <label class="mb-0.5 block font-semibold text-slate-700">Tebal Garis (pt)</label>
                                <input type="number" x-model.number="ts.border_width_pt" min="0.3" max="3" step="0.1" class="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono">
                            </div>
                            <div>
                                <label class="mb-0.5 block font-semibold text-slate-700">Font Tabel (px)</label>
                                <input type="number" x-model.number="ts.font_size" min="6" max="14" step="0.5" class="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono">
                            </div>
                            <div>
                                <label class="mb-0.5 block font-semibold text-slate-700">Padding Baris (px)</label>
                                <input type="number" x-model.number="ts.padding_y" min="1" max="12" step="0.5" class="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono">
                            </div>
                        </div>

                        <div>
                            <label class="mb-0.5 block font-semibold text-slate-700">Tinggi Area Tabel (mm, 0 = Otomatis)</label>
                            <input type="number" x-model.number="ts.min_body_height_mm" min="0" max="180" step="2" class="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono">
                        </div>
                    </div>

                    <div class="font-bold text-slate-800 pt-1">Daftar Kolom (Centang, Urutkan & Lebar)</div>
                    <template x-for="(col, idx) in tpl.table_columns" :key="col.key">
                        <div class="rounded border border-slate-200 bg-slate-50 p-2 space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-1.5 font-semibold cursor-pointer">
                                    <input type="checkbox" x-model="col.visible">
                                    <span x-text="col.key"></span>
                                </label>
                                <div class="flex gap-1">
                                    <button type="button" @click="moveCol(idx, -1)" class="cursor-pointer rounded border bg-white px-1.5 py-0.5">↑</button>
                                    <button type="button" @click="moveCol(idx, 1)" class="cursor-pointer rounded border bg-white px-1.5 py-0.5">↓</button>
                                </div>
                            </div>
                            <div class="grid grid-cols-12 gap-1.5">
                                <input type="text" x-model="col.label" placeholder="Header kolom" class="col-span-6 rounded border border-slate-300 bg-white px-2 py-1">
                                <input type="number" x-model.number="col.width_pct" min="4" max="80" class="col-span-3 rounded border border-slate-300 bg-white px-1.5 py-1" title="Lebar %">
                                <select x-model="col.align" class="col-span-3 rounded border border-slate-300 bg-white px-1 py-1">
                                    <option value="left">Kiri</option>
                                    <option value="center">Tgh</option>
                                    <option value="right">Knn</option>
                                </select>
                            </div>
                            <label x-show="ts.col_border_mode === 'custom'" class="flex items-center gap-1.5 text-[10px] text-slate-600 cursor-pointer pt-0.5">
                                <input type="checkbox" x-model="col.border_right"> Garis vertikal kanan kolom ini
                            </label>
                        </div>
                    </template>
                </div>

                {{-- Tab Properti Elemen Terpilih --}}
                <div x-show="panel==='props'" class="space-y-3">
                    <template x-if="!selectedEl">
                        <div class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-slate-400">
                            Klik salah satu elemen di kanvas kanan untuk mengatur posisi X/Y, ukuran W/H, font, atau teksnya.
                        </div>
                    </template>
                    <template x-if="selectedEl">
                        <div class="space-y-3">
                            <div class="rounded bg-brand-50 px-2.5 py-1.5 font-bold text-brand-800">
                                Elemen: <span x-text="selectedEl.type"></span> (<span x-text="selectedBand"></span>)
                            </div>
                            <div>
                                <label class="mb-1 block font-semibold">Label / Teks</label>
                                <textarea x-model="selectedEl.label" rows="2" class="w-full rounded border border-slate-300 px-2.5 py-1.5"></textarea>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="mb-1 block font-semibold">X (mm)</label>
                                    <input type="number" x-model.number="selectedEl.x" min="0" step="1" class="w-full rounded border border-slate-300 px-2 py-1 font-mono">
                                </div>
                                <div>
                                    <label class="mb-1 block font-semibold">Y (mm)</label>
                                    <input type="number" x-model.number="selectedEl.y" min="0" step="1" class="w-full rounded border border-slate-300 px-2 py-1 font-mono">
                                </div>
                                <div>
                                    <label class="mb-1 block font-semibold">Lebar W (mm)</label>
                                    <input type="number" x-model.number="selectedEl.w" min="8" step="1" class="w-full rounded border border-slate-300 px-2 py-1 font-mono">
                                </div>
                                <div>
                                    <label class="mb-1 block font-semibold">Tinggi H (mm)</label>
                                    <input type="number" x-model.number="selectedEl.h" min="4" step="1" class="w-full rounded border border-slate-300 px-2 py-1 font-mono">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="mb-1 block font-semibold">Font (px)</label>
                                    <input type="number" x-model.number="selectedEl.font_size" min="6" max="24" step="0.5" class="w-full rounded border border-slate-300 px-2 py-1">
                                </div>
                                <div>
                                    <label class="mb-1 block font-semibold">Rata Teks</label>
                                    <select x-model="selectedEl.align" class="w-full rounded border border-slate-300 px-2 py-1">
                                        <option value="left">Kiri</option>
                                        <option value="center">Tengah</option>
                                        <option value="right">Kanan</option>
                                    </select>
                                </div>
                            </div>
                            <div class="flex items-center justify-between">
                                <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="selectedEl.bold"> Tebal (Bold)</label>
                                <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" x-model="selectedEl.visible"> Tampilkan</label>
                            </div>
                            <template x-if="selectedEl.type === 'custom_text'">
                                <button type="button" @click="removeSelectedEl()" class="w-full cursor-pointer rounded bg-rose-600 py-1.5 font-semibold text-white">Hapus Teks Bebas</button>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Kanvas Kertas Interaktif --}}
        <div class="xl:col-span-8 rounded-xl border border-slate-300 bg-slate-200 p-4 overflow-auto min-h-[72vh]">
            <div class="mb-2 flex items-center justify-between text-[11px] text-slate-600">
                <span>Geser blok dengan mouse • Tarik sudut kanan bawah untuk ubah ukuran • Area cetak: <strong x-text="Math.round(contentW) + ' mm'"></strong></span>
                <span class="font-mono" x-text="tpl.paper_size + ' ' + tpl.orientation"></span>
            </div>

            <div class="mx-auto bg-white shadow-xl border border-slate-300 select-none"
                 :style="`width: ${paperW * pxPerMm}px; padding: ${Number(tpl.margin_mm||0) * pxPerMm}px;`">

                {{-- BAND 1: HEADER --}}
                <div class="relative border border-dashed border-blue-300 mb-2 overflow-hidden"
                     :style="`width: ${contentW * pxPerMm}px; height: ${Number(tpl.header_height_mm||40) * pxPerMm}px; ${gridBgStyle}`">
                    <span class="pointer-events-none absolute right-1 top-0.5 text-[9px] font-bold uppercase text-blue-400">Header (Geser Bebas)</span>

                    <template x-for="el in tpl.header_elements" :key="el.id">
                        <div x-show="el.visible"
                             @pointerdown.prevent="startDrag($event, 'header', el)"
                             class="absolute cursor-move rounded-xs overflow-hidden transition-shadow"
                             :class="selectedId === el.id ? 'ring-2 ring-brand-600 bg-brand-50/40 z-20' : 'border border-dashed border-slate-300 hover:border-brand-400 bg-white/70 z-10'"
                             :style="`left:${el.x*pxPerMm}px; top:${el.y*pxPerMm}px; width:${el.w*pxPerMm}px; height:${el.h*pxPerMm}px; text-align:${el.align}; font-size:${Math.max(7, (el.font_size||8.5) * zoom)}px; font-weight:${el.bold ? '700' : '400'}; line-height:1.25; padding:2px;`">
                            <template x-if="el.type === 'logo'">
                                <div class="h-full w-full flex items-center justify-center">
                                    <img x-show="logoUrl" :src="logoUrl" class="max-h-full max-w-full object-contain pointer-events-none">
                                    <span x-show="!logoUrl" class="text-[9px] text-slate-400">LOGO</span>
                                </div>
                            </template>
                            <template x-if="el.type === 'company_info'">
                                <div>
                                    <div class="font-bold text-[1.1em]" :style="`color:${tpl.accent_color}`" x-text="company.name || 'Nama Toko'"></div>
                                    <div x-show="isModern && company.tagline" class="text-[0.8em] text-slate-500" x-text="company.tagline"></div>
                                    <div class="text-[0.86em] text-slate-700" x-text="company.address || 'Alamat Toko'"></div>
                                    <div x-show="isModern" class="text-[0.84em] text-slate-600" x-text="'CP 1: ' + (company.cp1 || '-') + (company.cp2 ? ' | CP 2: ' + company.cp2 : '')"></div>
                                    <div x-show="!isModern && company.cp1" class="text-[0.86em] text-slate-700" x-text="'CP 1: ' + (company.cp1 || '-')"></div>
                                    <div x-show="!isModern && company.cp2" class="text-[0.86em] text-slate-700" x-text="'CP 2: ' + (company.cp2 || '-')"></div>
                                </div>
                            </template>
                            <template x-if="el.type === 'doc_qr' || el.type === 'customer_qr' || el.type === 'unit_qr'">
                                <div class="h-full w-full flex flex-col items-center justify-center">
                                    <img :src="qrSampleUrl" class="h-[80%] w-[80%] object-contain pointer-events-none">
                                    <span class="text-[7px] text-slate-500 leading-none truncate" x-text="el.label"></span>
                                </div>
                            </template>
                            <template x-if="el.type === 'doc_title'">
                                <div class="font-bold" :style="`color:${tpl.accent_color}`" x-text="el.label"></div>
                            </template>
                            <template x-if="el.type === 'doc_meta'">
                                <div>
                                    <div x-show="docType === 'service_receipt' && isModern" class="text-[0.9em] leading-snug">
                                        <div>No: <strong>000145</strong></div>
                                        <div>Tgl: 27 Des 2026</div>
                                    </div>
                                    <div x-show="docType === 'service_receipt' && !isModern" class="text-[0.9em] leading-snug">
                                        <div><span class="inline-block w-[42%]">Receipt No.</span>: <span>000145</span></div>
                                        <div><span class="inline-block w-[42%]">Receive Date</span>: <span>27 Des 2026</span></div>
                                    </div>
                                    <div x-show="docType === 'sales_invoice' && isModern" class="text-[0.9em] leading-snug">
                                        <div>No: <strong>1314</strong></div>
                                        <div>Tgl: 18 Des 2026</div>
                                        <div>Status: <strong :style="`color:${tpl.accent_color}`">Lunas</strong></div>
                                    </div>
                                    <div x-show="docType === 'sales_invoice' && !isModern && tpl.paper_size !== '80mm'" class="text-[0.9em] leading-snug">
                                        <div><span class="inline-block w-[40%]">Invoice No.</span>: <span>1314</span></div>
                                        <div><span class="inline-block w-[40%]">Invoice Date</span>: <span>18 Des 2026</span></div>
                                    </div>
                                    <div x-show="docType === 'sales_invoice' && !isModern && tpl.paper_size === '80mm'" class="text-[0.9em]">
                                        <div>No: <strong>PC-INV-001</strong></div>
                                        <div>Tgl: 27 Des 2026</div>
                                        <div>Status: <strong>Lunas</strong></div>
                                    </div>
                                </div>
                            </template>
                            <template x-if="el.type === 'customer_info'">
                                <div class="h-full">
                                    <div x-show="isModern" class="h-full bg-slate-50 border border-slate-300 px-1.5 py-0.5 leading-tight text-[0.86em]" :style="`border-left: 3px solid ${tpl.accent_color}`">
                                        <div class="text-[0.78em] font-bold uppercase" :style="`color:${tpl.accent_color}`" x-text="docType === 'service_receipt' ? 'Pelanggan' : 'Kepada / Customer'"></div>
                                        <div class="font-bold" x-text="docType === 'service_receipt' ? 'Rayyan' : 'User'"></div>
                                        <div class="text-slate-600 text-[0.88em]" x-text="docType === 'service_receipt' ? 'CUST-0001 • 081336671977' : 'CUST-0058 • 081234567890'"></div>
                                        <div class="text-slate-500 text-[0.84em]">Pangsud 150A, Gresik</div>
                                    </div>
                                    <div x-show="!isModern && docType === 'service_receipt'" class="flex items-start gap-1 text-[0.88em] h-full">
                                        <span class="shrink-0 pt-0.5 whitespace-nowrap">Customer :</span>
                                        <div class="flex-1 border border-slate-900 bg-white px-1.5 py-0.5 leading-tight">
                                            <div>Rayyan</div>
                                            <div class="text-[0.9em]">Pangsud 150A, Gresik</div>
                                            <div class="text-[0.9em]">081336671977</div>
                                        </div>
                                    </div>
                                    <div x-show="!isModern && docType === 'sales_invoice' && tpl.paper_size !== '80mm'" class="text-[0.88em] h-full">
                                        <div class="font-bold mb-0.5"><span class="inline-block w-[22%]">Customer :</span> CUST-001 - User</div>
                                        <div class="ml-[22%] border border-slate-900 bg-white px-1.5 py-0.5 leading-tight">
                                            <div>User</div>
                                            <div class="text-[0.9em]">Jl. Pangsud 150A, Gresik</div>
                                            <div class="text-[0.9em]">081234567890</div>
                                        </div>
                                    </div>
                                    <div x-show="!isModern && docType === 'sales_invoice' && tpl.paper_size === '80mm'" class="text-[0.9em] bg-slate-50/90 h-full px-1">
                                        <strong>Pelanggan:</strong> Budi Santoso<br>
                                        <span class="text-slate-500">CUST-0001 • 081234567890</span>
                                    </div>
                                </div>
                            </template>
                            <template x-if="el.type === 'ref_ticket' || el.type === 'unit_info'">
                                <div class="text-[0.88em] bg-slate-50/90 h-full px-1">
                                    <strong>Unit:</strong> Lenovo ThinkPad T14<br>
                                    <span class="text-slate-500">DEV-PC-001 • SN: PF2ABC</span>
                                </div>
                            </template>
                            <template x-if="el.type === 'custom_text'">
                                <div class="whitespace-pre-wrap" x-text="el.label"></div>
                            </template>

                            {{-- Handle Resize --}}
                            <div @pointerdown.stop.prevent="startResize($event, 'header', el)"
                                 class="absolute right-0 bottom-0 h-3 w-3 bg-brand-600 cursor-se-resize rounded-tl-xs opacity-70 hover:opacity-100"></div>
                        </div>
                    </template>
                </div>

                {{-- BAND 2: TABEL DETAIL DINAMIS (Klik untuk edit gaya & kolom di panel kiri) --}}
                <div @click="panel='columns'; selectedId=null; selectedBand=null;"
                     class="mb-2 cursor-pointer rounded-xs transition-shadow"
                     :class="panel === 'columns' ? 'ring-2 ring-brand-500/60' : 'hover:ring-1 hover:ring-brand-300'"
                     title="Klik untuk mengedit kolom & garis tabel">
                    <table class="w-full border-collapse" :style="previewTableStyle()">
                        <thead>
                            <tr>
                                <template x-for="(col, idx) in tpl.table_columns.filter(c => c.visible)" :key="col.key">
                                    <th :style="previewThStyle(col, idx, tpl.table_columns.filter(c => c.visible))" x-text="col.label"></th>
                                </template>
                            </tr>
                        </thead>
                        <tbody class="text-slate-900">
                            <template x-if="docType === 'service_receipt'">
                                <tr class="align-top">
                                    <template x-for="(col, idx) in tpl.table_columns.filter(c => c.visible)" :key="col.key">
                                        <td :style="previewTdStyle(col, idx, tpl.table_columns.filter(c => c.visible)) + `; height:${Number(ts.min_body_height_mm||0) > 0 ? Math.min(260, Number(ts.min_body_height_mm)*pxPerMm) : (tpl.paper_size === '80mm' ? 54 : (tpl.paper_size === '1_3_A4' || tpl.paper_size === 'A6' ? 76 : 112))}px;`">
                                            <div x-show="col.key === 'item'">
                                                <div class="font-semibold">Laptop Toshiba L645</div>
                                                <div class="text-[0.8em] text-slate-500">DEV-PC-001 • SN: PF2ABC</div>
                                                <div class="text-[0.78em] text-slate-600 mt-0.5">Unit Ditinggal di Toko</div>
                                            </div>
                                            <div x-show="col.key === 'accessories'">
                                                <div><strong>Kelengkapan:</strong> Charger / Adaptor, Tas</div>
                                                <div class="text-[0.84em] text-slate-600 mt-0.5"><strong>Kondisi:</strong> Bodi mulus, baut lengkap</div>
                                            </div>
                                            <div x-show="col.key === 'description'">
                                                <div>Maintenance, Ganti SSD, install</div>
                                                <div class="text-[0.82em] text-slate-500 mt-0.5">Estimasi: 3 Hari</div>
                                            </div>
                                            <span x-show="col.key === 'qty'">1</span>
                                            <span x-show="col.key === 'unit'">Unit</span>
                                            <div x-show="col.key === 'amount'">
                                                <div class="font-semibold">Rp 400.000</div>
                                                <div class="text-[0.76em] text-slate-500">Jasa 150.000 • Part 250.000</div>
                                            </div>
                                            <span x-show="col.key === 'field'"><strong>Keluhan Awal</strong></span>
                                            <span x-show="col.key === 'value'">Maintenance, Ganti SSD, install</span>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                            <template x-if="docType === 'sales_invoice'">
                                <tr class="align-top">
                                    <template x-for="(col, idx) in tpl.table_columns.filter(c => c.visible)" :key="col.key">
                                        <td :style="previewTdStyle(col, idx, tpl.table_columns.filter(c => c.visible))">
                                            <span x-show="col.key === 'no'">1</span>
                                            <img x-show="col.key === 'item_qr'" :src="qrSampleUrl" class="h-5 w-5 mx-auto">
                                            <div x-show="col.key === 'item'">
                                                <div>Laptop Lenovo ThinkPad T14</div>
                                                <div class="text-[0.8em] text-slate-500">DEV-PC-001 • SN: PF2ABC</div>
                                            </div>
                                            <div x-show="col.key === 'description'">
                                                <div>Perbaikan Laptop & Ganti IC</div>
                                                <div class="text-[0.8em] text-slate-500">Ref: PC-SRV-001 • Kelengkapan: Charger</div>
                                            </div>
                                            <span x-show="col.key === 'qty'">1</span>
                                            <span x-show="col.key === 'unit'">Unit</span>
                                            <span x-show="col.key === 'price'">1.320.000</span>
                                            <span x-show="col.key === 'warranty'">30 hr</span>
                                            <span x-show="col.key === 'subtotal'">1.320.000</span>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                            <template x-if="docType === 'sales_invoice'">
                                <tr class="align-top">
                                    <template x-for="(col, idx) in tpl.table_columns.filter(c => c.visible)" :key="col.key">
                                        <td :style="previewTdStyle(col, idx, tpl.table_columns.filter(c => c.visible)) + `; height:${Number(ts.min_body_height_mm||0) > 0 ? Math.min(200, Math.max(36, Number(ts.min_body_height_mm)*pxPerMm - 42)) : 68}px;`">
                                            <span x-show="col.key === 'no'">2</span>
                                            <div x-show="col.key === 'item'">Keyboard Lenovo T14</div>
                                            <span x-show="col.key === 'description'">Keyboard Lenovo ThinkPad T14</span>
                                            <span x-show="col.key === 'qty'">1</span>
                                            <span x-show="col.key === 'unit'">Pcs</span>
                                            <span x-show="col.key === 'price'">400.000</span>
                                            <span x-show="col.key === 'warranty'">90 hr</span>
                                            <span x-show="col.key === 'subtotal'">400.000</span>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- BAND 3: FOOTER --}}
                <div class="relative border border-dashed border-emerald-300 overflow-hidden"
                     :style="`width: ${contentW * pxPerMm}px; height: ${Number(tpl.footer_height_mm||40) * pxPerMm}px; ${gridBgStyle}`">
                    <span class="pointer-events-none absolute right-1 top-0.5 text-[9px] font-bold uppercase text-emerald-500">Footer (Geser Bebas)</span>

                    <template x-for="el in tpl.footer_elements" :key="el.id">
                        <div x-show="el.visible"
                             @pointerdown.prevent="startDrag($event, 'footer', el)"
                             class="absolute cursor-move rounded-xs overflow-hidden transition-shadow"
                             :class="selectedId === el.id ? 'ring-2 ring-brand-600 bg-brand-50/40 z-20' : 'border border-dashed border-slate-300 hover:border-brand-400 bg-white/70 z-10'"
                             :style="`left:${el.x*pxPerMm}px; top:${el.y*pxPerMm}px; width:${el.w*pxPerMm}px; height:${el.h*pxPerMm}px; text-align:${el.align}; font-size:${Math.max(7, (el.font_size||8) * zoom)}px; font-weight:${el.bold ? '700' : '400'}; line-height:1.25; padding:2px;`">
                            <template x-if="el.type === 'terbilang'">
                                <div class="italic text-slate-700 bg-slate-50 px-1 h-full flex items-center">Terbilang: Enam Ratus Lima Puluh Ribu Rupiah</div>
                            </template>
                            <template x-if="el.type === 'totals_box'">
                                <div class="text-[0.9em] space-y-0.5 px-1">
                                    <template x-if="docType === 'sales_invoice' && tpl.paper_size !== '80mm'">
                                        <div class="space-y-0.5">
                                            <div class="flex justify-between"><span>Sub Total :</span><span>3.040.000</span></div>
                                            <div class="flex justify-between"><span>Discount :</span><span>0</span></div>
                                            <div class="flex justify-between font-bold pt-1" :style="isModern ? `border-top: 1.5px solid ${tpl.accent_color}; color:${tpl.accent_color}` : ''"><span>Total Invoice :</span><span>3.040.000</span></div>
                                        </div>
                                    </template>
                                    <template x-if="!(docType === 'sales_invoice' && tpl.paper_size !== '80mm')">
                                        <div class="space-y-0.5">
                                            <div class="flex justify-between"><span>Grand Total</span><strong>Rp 650.000</strong></div>
                                            <div class="flex justify-between text-emerald-700"><span>Potongan DP</span><span>- Rp 150.000</span></div>
                                            <div class="flex justify-between border-t border-slate-400 pt-0.5 font-bold"><span>Dibayar</span><span>Rp 500.000</span></div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="el.type === 'warranty_qr' || el.type === 'tracking_qr'">
                                <div class="h-full w-full flex flex-col items-center justify-center">
                                    <img :src="qrSampleUrl" class="h-[78%] w-[78%] object-contain pointer-events-none">
                                    <span class="text-[7px] text-slate-500 leading-none truncate" x-text="el.label"></span>
                                </div>
                            </template>
                            <template x-if="el.type === 'payment_qris'">
                                <div class="h-full w-full flex flex-col items-center justify-center">
                                    <img x-show="qrisUrl" :src="qrisUrl" class="h-[78%] w-[78%] object-contain pointer-events-none">
                                    <div x-show="!qrisUrl" class="h-[70%] w-[70%] border border-slate-300 flex items-center justify-center text-[8px] text-slate-400">QRIS</div>
                                    <span class="text-[7px] text-slate-500 leading-none truncate" x-text="company.qris_label || 'QRIS'"></span>
                                </div>
                            </template>
                            <template x-if="el.type === 'bank_info'">
                                <div class="text-[0.88em] px-1">
                                    <strong>Transfer Bank:</strong><br>
                                    <span x-text="(company.bank_name || 'BCA') + ' ' + (company.bank_account_no || '1234567890')"></span><br>
                                    <span class="text-slate-500" x-text="'a.n. ' + (company.bank_account_holder || company.name || '-')"></span>
                                </div>
                            </template>
                            <template x-if="el.type === 'terms'">
                                <div class="h-full">
                                    <div x-show="isModern" class="h-full bg-slate-50 border border-slate-300 px-1.5 py-0.5 flex flex-col text-left leading-snug" :style="`border-top: 2px solid ${tpl.accent_color}`">
                                        <div class="font-bold text-[0.88em]" :style="`color:${tpl.accent_color}`">Keterangan</div>
                                        <div class="text-[0.8em] text-slate-600 whitespace-pre-wrap flex-1" x-text="el.label"></div>
                                        <div x-show="docType === 'sales_invoice'" class="text-[0.82em] pt-0.5">Garansi: <strong>30 Hari</strong></div>
                                    </div>
                                    <div x-show="!isModern && docType === 'service_receipt'" class="border border-slate-900 bg-white h-full flex flex-col text-left">
                                        <div class="border-b border-slate-900 px-1.5 py-0.5 font-bold text-[0.92em]">Keterangan</div>
                                        <div class="px-1.5 py-0.5 text-[0.86em] leading-snug whitespace-pre-wrap" x-text="el.label"></div>
                                    </div>
                                    <div x-show="!isModern && docType === 'sales_invoice' && tpl.paper_size !== '80mm'" class="border border-slate-900 bg-white h-full flex flex-col text-left">
                                        <div class="border-b border-slate-900 px-1.5 py-0.5 text-[0.92em]">Keterangan:</div>
                                        <div class="px-1.5 py-0.5 flex-1 flex flex-col justify-end text-[0.85em] leading-snug">
                                            <div class="text-[0.8em] text-slate-600 mb-0.5 whitespace-pre-wrap" x-text="el.label"></div>
                                            <div>Garansi _______________ Bulan</div>
                                        </div>
                                    </div>
                                    <div x-show="!isModern && docType === 'sales_invoice' && tpl.paper_size === '80mm'" class="text-[0.88em] text-slate-600 whitespace-pre-wrap px-0.5" x-text="el.label"></div>
                                </div>
                            </template>
                            <template x-if="el.type === 'custom_text'">
                                <div class="text-[0.88em] text-slate-600 whitespace-pre-wrap px-0.5" x-text="el.label"></div>
                            </template>
                            <template x-if="el.type === 'signature'">
                                <div class="h-full flex flex-col justify-between items-center text-[0.9em]">
                                    <span x-text="el.label"></span>
                                    <span class="w-4/5 border-t border-slate-900 text-[0.85em] text-slate-700" x-text="(docType === 'sales_invoice' && el.id === 'sig_2') ? 'Admin' : '( .................... )'"></span>
                                </div>
                            </template>

                            {{-- Handle Resize --}}
                            <div @pointerdown.stop.prevent="startResize($event, 'footer', el)"
                                 class="absolute right-0 bottom-0 h-3 w-3 bg-emerald-600 cursor-se-resize rounded-tl-xs opacity-70 hover:opacity-100"></div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
