import html2canvas from 'html2canvas-pro';
import { jsPDF } from 'jspdf';

window.exportElementToPdf = async (element, filename = 'export.pdf') => {
    const target = typeof element === 'string' ? document.getElementById(element) : element;

    if (!target) {
        return;
    }

    const canvas = await html2canvas(target, { useCORS: true, scale: 2 });
    const image = canvas.toDataURL('image/png');
    const pdf = new jsPDF({
        orientation: canvas.width > canvas.height ? 'landscape' : 'portrait',
        unit: 'px',
        format: [canvas.width, canvas.height],
    });

    pdf.addImage(image, 'PNG', 0, 0, canvas.width, canvas.height);
    pdf.save(filename);
};
