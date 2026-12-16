// File: FrontEnd/assets/js/pdf_reports.js
// Shared IT-Industry PDF Reporting Module (MIS Report, Executive Summary, Audit Trail, Combined Multi-Module PDF)
// Requires jsPDF UMD (window.jspdf.jsPDF) and jspdf-autotable plugin.
(function () {
    'use strict';

    function pdfText(val) {
        if (val === null || val === undefined) return '-';
        return String(val)
            .replace(/\u20B1/g, 'PHP ')
            .replace(/\u2014|\u2013/g, '-')
            .replace(/\u00B7/g, '|')
            .replace(/[\u2018\u2019]/g, "'")
            .replace(/[\u201C\u201D]/g, '"')
            .replace(/\u2026/g, '...')
            .replace(/[^\x20-\x7E\r\n]/g, ' ')
            .trim() || '-';
    }

    function ensurePdfLibs() {
        const jsPDFCtor = window.jspdf && window.jspdf.jsPDF ? window.jspdf.jsPDF : null;
        if (!jsPDFCtor) {
            throw new Error('PDF library failed to load. Please check your internet connection and refresh.');
        }
        const testDoc = new jsPDFCtor();
        if (typeof testDoc.autoTable !== 'function') {
            throw new Error('PDF table plugin failed to load. Please refresh and try again.');
        }
        return jsPDFCtor;
    }

    function appendReportModule(doc, report, moduleIndex, totalModules) {
        if (moduleIndex > 0) {
            doc.addPage();
        }
        const pageW = doc.internal.pageSize.getWidth();
        const pageH = doc.internal.pageSize.getHeight();
        const marginX = 36;
        const contentW = pageW - marginX * 2;
        const meta = report.meta || {};

        // 1. Clean Print-Ready Typographic Header (White Paper, Single Green Rule)
        doc.setFillColor(31, 168, 85); // #1fa855
        doc.rect(marginX, 28, contentW, 2.2, 'F');

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.2);
        doc.setTextColor(31, 168, 85);
        doc.text('IFUEL-MO: AN IOT-BASED FUEL MONITORING AND SMART REFUELING DECISION SUPPORT SYSTEM', marginX, 42);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(107, 114, 128);
        const partPrefix = totalModules > 1 ? `Part ${moduleIndex + 1} of ${totalModules}  |  ` : '';
        doc.text(partPrefix + pdfText(report.category || 'System Report'), marginX, 55);

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(16);
        doc.setTextColor(17, 24, 39);
        doc.text(pdfText(report.title || 'System Report'), marginX, 76);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.8);
        doc.setTextColor(75, 85, 99);
        const subLines = doc.splitTextToSize(pdfText(report.subtitle || ''), contentW);
        doc.text(subLines.slice(0, 2), marginX, 91);

        let cursorY = 91 + Math.min(2, subLines.length) * 11 + 6;
        doc.setDrawColor(209, 213, 219);
        doc.setLineWidth(0.75);
        doc.line(marginX, cursorY, marginX + contentW, cursorY);
        cursorY += 12;

        // 2. Flat Metadata Row (Hairline Dividers, No Rounded Boxes)
        const metaCols = [
            { label: 'Document Ref', val: pdfText(meta.ref_id || 'IFM-RPT') },
            { label: 'Prepared By', val: pdfText((meta.generated_by || 'Admin') + (meta.role ? ' - ' + meta.role : '')) },
            { label: 'Coverage', val: pdfText(meta.date_range || 'All-Time') },
            { label: 'Generated On', val: pdfText(meta.generated_at || '') },
        ];
        const colW = contentW / metaCols.length;
        metaCols.forEach((m, idx) => {
            const x = marginX + idx * colW;
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(7.2);
            doc.setTextColor(107, 114, 128);
            doc.text(m.label, x, cursorY + 8);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.2);
            doc.setTextColor(17, 24, 39);
            const clipped = doc.splitTextToSize(m.val, colW - 10)[0] || '-';
            doc.text(clipped, x, cursorY + 20);
        });
        cursorY += 28;
        doc.setDrawColor(229, 231, 235);
        doc.setLineWidth(0.5);
        doc.line(marginX, cursorY, marginX + contentW, cursorY);
        cursorY += 12;

        // 3. Flat Summary Stat Strip (Single Row with Vertical Hairlines)
        const kpis = Array.isArray(report.kpis) ? report.kpis.slice(0, 4) : [];
        if (kpis.length > 0) {
            const kpiW = contentW / kpis.length;
            kpis.forEach((k, idx) => {
                const x = marginX + idx * kpiW;
                if (idx > 0) {
                    doc.setDrawColor(229, 231, 235);
                    doc.line(x - 6, cursorY + 2, x - 6, cursorY + 30);
                }
                doc.setFont('helvetica', 'normal');
                doc.setFontSize(7.5);
                doc.setTextColor(107, 114, 128);
                doc.text(pdfText(k.label), x, cursorY + 10);

                doc.setFont('helvetica', 'bold');
                doc.setFontSize(11);
                doc.setTextColor(17, 24, 39);
                const valLine = doc.splitTextToSize(pdfText(k.value), kpiW - 12)[0] || '-';
                doc.text(valLine, x, cursorY + 26);
            });
            cursorY += 36;
            doc.setDrawColor(229, 231, 235);
            doc.line(marginX, cursorY, marginX + contentW, cursorY);
            cursorY += 14;
        }

        // 4. Summary Notes (Minimal Left Rule, No Pastel Callout Card)
        const highlights = Array.isArray(report.highlights) ? report.highlights.filter(Boolean) : [];
        if (highlights.length > 0) {
            const bulletLines = [];
            highlights.forEach(h => {
                const wrapped = doc.splitTextToSize('- ' + pdfText(h), contentW - 14);
                wrapped.forEach(w => bulletLines.push(w));
            });
            const blockH = 14 + bulletLines.length * 11.5;
            doc.setFillColor(31, 168, 85);
            doc.rect(marginX, cursorY, 2, blockH, 'F');

            doc.setFont('helvetica', 'bold');
            doc.setFontSize(8.2);
            doc.setTextColor(17, 24, 39);
            doc.text('Summary Notes', marginX + 10, cursorY + 9);

            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.4);
            doc.setTextColor(55, 65, 81);
            doc.text(bulletLines, marginX + 10, cursorY + 22);
            cursorY += blockH + 14;
        }

        // 5. Clean Print Data Tables (Subtle Horizontal Rules)
        const sections = Array.isArray(report.sections) ? report.sections : [];
        sections.forEach(sec => {
            if (cursorY > pageH - 110) {
                doc.addPage();
                cursorY = 44;
            }
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(10);
            doc.setTextColor(17, 24, 39);
            doc.text(pdfText(sec.heading || 'Report Section'), marginX, cursorY);
            cursorY += 6;

            const cols = (sec.columns || []).map(c => pdfText(c));
            let rows = (sec.rows || []).map(r => (Array.isArray(r) ? r.map(pdfText) : []));
            if (rows.length === 0 && cols.length > 0) {
                const emptyRow = ['No records recorded for the selected date range.'];
                while (emptyRow.length < cols.length) emptyRow.push('');
                rows = [emptyRow];
            }

            doc.autoTable({
                startY: cursorY,
                head: [cols],
                body: rows,
                margin: { left: marginX, right: marginX, bottom: 44 },
                theme: 'plain',
                styles: {
                    font: 'helvetica',
                    fontSize: 7.8,
                    cellPadding: { top: 4.5, right: 5, bottom: 4.5, left: 5 },
                    textColor: [31, 41, 55],
                    lineColor: [229, 231, 235],
                    lineWidth: { bottom: 0.4 },
                    overflow: 'linebreak',
                },
                headStyles: {
                    fillColor: [243, 244, 246],
                    textColor: [17, 24, 39],
                    fontStyle: 'bold',
                    fontSize: 7.8,
                    lineColor: [156, 163, 175],
                    lineWidth: { top: 0.6, bottom: 1.0 },
                },
                alternateRowStyles: {
                    fillColor: [250, 250, 251],
                },
            });
            cursorY = (doc.lastAutoTable?.finalY || cursorY + 40) + 18;
        });
    }

    function renderReportsToPdf(reportsList, fileNamePrefix) {
        const JsPDF = ensurePdfLibs();
        const doc = new JsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' });
        const pageW = doc.internal.pageSize.getWidth();
        const pageH = doc.internal.pageSize.getHeight();
        const marginX = 36;

        reportsList.forEach((rep, idx) => {
            appendReportModule(doc, rep, idx, reportsList.length);
        });

        // Unified Footer with Page Numbers across all pages
        const totalPages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= totalPages; i++) {
            doc.setPage(i);
            doc.setDrawColor(203, 213, 225);
            doc.line(marginX, pageH - 30, pageW - marginX, pageH - 30);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(7.5);
            doc.setTextColor(100, 116, 139);
            doc.text('IFUEL-MO Whole-System Reporting Module  |  Prepared for Management & Operational Review', marginX, pageH - 18);
            doc.text(`Page ${i} of ${totalPages}`, pageW - marginX, pageH - 18, { align: 'right' });
        }

        const firstType = reportsList.length === 1 ? (reportsList[0]?.meta?.report_type || 'report') : 'combined_system_report';
        const safeSlug = String(fileNamePrefix || firstType).replace(/[^a-z0-9_-]+/gi, '_').toLowerCase();
        const stamp = new Date().toISOString().slice(0, 10).replace(/-/g, '');
        doc.save(`ifuelmo_${safeSlug}_${stamp}.pdf`);
    }

    async function exportPdfFromUrl(url, fileNamePrefix, triggerBtn, notifyFn) {
        const notify = typeof notifyFn === 'function' ? notifyFn : (msg) => alert(msg);
        const origHtml = triggerBtn ? triggerBtn.innerHTML : '';
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Building PDF...';
        }
        try {
            const res = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Unable to generate PDF report.');
            }
            const reportsList = (data.combined && Array.isArray(data.reports))
                ? data.reports
                : (data.report ? [data.report] : []);
            if (!reportsList.length) {
                throw new Error('No report sections returned.');
            }
            renderReportsToPdf(reportsList, fileNamePrefix);
            notify(`PDF downloaded (${reportsList.length} section${reportsList.length === 1 ? '' : 's'}).`, 'success');
        } catch (err) {
            console.error('PDF export error:', err);
            notify(err.message || 'Failed to export PDF report.', 'error');
        } finally {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.innerHTML = origHtml;
            }
        }
    }

    window.IFuelMoPdf = {
        renderReportToPdf: (rep, prefix) => renderReportsToPdf([rep], prefix),
        renderReportsToPdf,
        exportPdfFromUrl,
    };
})();
