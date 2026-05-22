const sidebar = document.getElementById("sidebar");

// Sidebar state from localStorage
if (localStorage.getItem("sidebarCollapsed") === "true") {
  sidebar.classList.add("collapsed");
}

function toggleSidebar() {
  sidebar.classList.toggle("collapsed");
  localStorage.setItem("sidebarCollapsed", sidebar.classList.contains("collapsed"));
}

// Highlight active link
const currentPage = window.location.pathname.split("/").pop();
const links = sidebar.querySelectorAll("a");
links.forEach(link => {
  if (link.getAttribute("href") === currentPage) {
    link.classList.add("active");
  }
});
