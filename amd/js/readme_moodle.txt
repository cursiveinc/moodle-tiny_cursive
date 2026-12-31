html2pdf.js 0.10.1
==================

Source: https://github.com/eKoopmans/html2pdf.js (dist/html2pdf.bundle.min.js)

Local change
------------
The jsPDF output type "pdfobjectnewwindow" is removed. It was the only code in the plugin that
could load a script from another site (cdnjs.cloudflare.com), and the plugin only uses save().

After updating the library, delete the text from

    case"pdfobjectnewwindow":

up to, but not including,

    case"pdfjsnewwindow":

and check that the file no longer contains "cdnjs". Then export a PDF from a writing report.
