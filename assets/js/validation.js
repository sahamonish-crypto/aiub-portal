document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("docForm");
  if (!form) return;

  const maxBytes = 5 * 1024 * 1024;

  function validatePdfInput(input, label) {
    if (!input.files || input.files.length === 0) return null; // optional
    const f = input.files[0];
    if (f.size > maxBytes) return `${label} must be 5MB or less.`;
    if (!f.name.toLowerCase().endsWith(".pdf")) return `${label} must be a .pdf file.`;
    if (f.type !== "application/pdf") return `${label} must be a valid PDF.`;
    return null;
  }

  form.addEventListener("submit", (e) => {
    const cv = form.querySelector('input[name="cv"]');
    const proposal = form.querySelector('input[name="proposal"]');
    const errors = [];
    const e1 = validatePdfInput(cv, "CV");
    const e2 = validatePdfInput(proposal, "Proposal");
    if (e1) errors.push(e1);
    if (e2) errors.push(e2);
    if (errors.length) {
      e.preventDefault();
      alert(errors.join("\n"));
    }
  });
});
