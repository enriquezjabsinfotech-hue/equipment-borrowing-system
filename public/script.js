function load(key, fallback) {
    try {
        const value = localStorage.getItem(key);
        return value === null ? fallback : JSON.parse(value);
    } catch {
        return fallback;
    }
}

let equipment = [];
let adminEquipment = [];
let requests = [];
let managedUsers = [];
let profile = load("ccsProfile", {
    name: "Student",
    studentNumber: "",
    email: ""
});
let currentUser = null;

const $ = id => document.getElementById(id);

let mode = "login";
let toastTimer;

function save() {
    localStorage.setItem("ccsProfile", JSON.stringify(profile));
}

function toast(message) {
    $("toast").textContent = message;
    $("toast").classList.add("show");

    clearTimeout(toastTimer);

    toastTimer = setTimeout(() => {
        $("toast").classList.remove("show");
    }, 3000);
}

function setMode(next) {
    mode = next;

    const signup = mode === "signup";

    $("loginTab").classList.toggle("selected", !signup);
    $("signupTab").classList.toggle("selected", signup);

    $("nameWrap").hidden = !signup;
    $("authName").required = signup;
    $("passwordConfirmationWrap").hidden = !signup;
    $("authPasswordConfirmation").required = signup;
    $("authPassword").minLength = signup ? 8 : 1;
    $("authPassword").autocomplete = signup ? "new-password" : "current-password";
    if (signup) {
        $("authPassword").setAttribute("pattern", "(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9]).{8,}");
    } else {
        $("authPassword").removeAttribute("pattern");
    }

    $("authTitle").textContent = signup
        ? "Create your account"
        : "Welcome back";

    $("authSub").textContent = signup
        ? "Sign up to access the borrowing portal."
        : "Sign in to continue to your dashboard.";

    $("authSubmit").innerHTML = signup
        ? 'Create Account <span>→</span>'
        : 'Sign In <span>→</span>';

    $("authHint").textContent = signup
        ? "Use at least 8 characters with an uppercase letter, a lowercase letter, and a number."
        : "Sign in with your email and password.";

    $("switchCopy").innerHTML = signup
        ? 'Already have an account? <button type="button" id="switchButton">Sign in</button>'
        : 'New to the portal? <button type="button" id="switchButton">Create an account</button>';

    $("switchButton").addEventListener(
        "click",
        () => setMode(signup ? "login" : "signup")
    );
}

$("loginTab").addEventListener("click", () => {
    setMode("login");
});

$("signupTab").addEventListener("click", () => {
    setMode("signup");
});

$("authForm").addEventListener("submit", event => {
    event.preventDefault();
    submitAuthForm();
});

function xsrfToken() {
    const cookie = document.cookie
        .split(";")
        .map(value => value.trim())
        .find(value => value.startsWith("XSRF-TOKEN="));

    return cookie ? decodeURIComponent(cookie.slice("XSRF-TOKEN=".length)) : "";
}

async function apiRequest(path, { method = "GET", payload } = {}) {
    const headers = {
        Accept: "application/json",
        "X-XSRF-TOKEN": xsrfToken()
    };
    const options = {
        method,
        headers,
        credentials: "same-origin"
    };

    if (payload !== undefined) {
        headers["Content-Type"] = "application/json";
        options.body = JSON.stringify(payload);
    }

    let response;

    try {
        response = await fetch(path, options);
    } catch {
        throw new Error("Unable to reach the server. Check your connection and try again.");
    }

    const data = response.status === 204
        ? null
        : await response.json().catch(() => null);

    if (!response.ok) {
        const validationErrors = data && data.errors
            ? Object.values(data.errors).flat()
            : [];
        const error = new Error(
            validationErrors[0] || (data && data.message) || "The request could not be completed."
        );
        error.status = response.status;
        throw error;
    }

    if (response.status !== 204 && !data) {
        throw new Error("The server returned an invalid response.");
    }

    return data;
}

function authRequest(endpoint, payload) {
    return apiRequest(`/api/auth/${endpoint}`, {
        method: payload === undefined ? "GET" : "POST",
        payload
    });
}

function setAuthenticatedProfile(user) {
    currentUser = user;
    profile = {
        name: user.name,
        studentNumber: user.student_number || "",
        email: user.email
    };
    save();
}

async function submitAuthForm() {
    const submitButton = $("authSubmit");
    const email = $("authEmail").value.trim();
    const password = $("authPassword").value;

    submitButton.disabled = true;

    try {
        if (mode === "signup") {
            await authRequest("register", {
                name: $("authName").value.trim(),
                email,
                password,
                password_confirmation: $("authPasswordConfirmation").value
            });

            $("authForm").reset();
            $("authEmail").value = email;
            setMode("login");
            toast("Account created. Please sign in.");
            return;
        }

        const response = await authRequest("login", { email, password });
        setAuthenticatedProfile(response.user);
        await openApp();
        toast("Signed in successfully.");
    } catch (error) {
        toast(error.message);
    } finally {
        submitButton.disabled = false;
    }
}

async function restoreSession() {
    try {
        const response = await authRequest("me");
        setAuthenticatedProfile(response.user);
        await openApp();
    } catch (error) {
        if (error.status !== 401) {
            toast(error.message);
        }
    }
}

function setRoleViews() {
    const role = currentUser.role;
    const isAdmin = role === "admin";

    document.querySelectorAll("[data-role]").forEach(element => {
        element.hidden = element.dataset.role !== role;
    });

    $("accountRole").textContent = isAdmin ? "Administrator" : "Student";
    $("dashboardEyebrow").textContent = isAdmin ? "ADMIN DASHBOARD" : "STUDENT DASHBOARD";
    $("welcomeHeading").textContent = isAdmin
        ? "Review requests before equipment is released."
        : "Your equipment, all in one place.";
    $("welcomeDescription").textContent = isAdmin
        ? "Check each student's request, purpose, and borrowing dates before approving or rejecting it."
        : "Browse available items and send a request when you need equipment for class or school activities.";
    $("dashboardAction").dataset.page = isAdmin ? "requests" : "equipment";
    $("dashboardAction").textContent = isAdmin ? "Review Requests →" : "Browse Equipment →";
    $("guideTitle").textContent = isAdmin ? "Review Checklist" : "Quick Guide";
    $("guideSubtitle").textContent = isAdmin
        ? "Before approving a request"
        : "How to borrow an item";
    $("guideStepOneTitle").textContent = isAdmin ? "Review the Student" : "Choose Equipment";
    $("guideStepOneDescription").textContent = isAdmin
        ? "Check the requester's name and account."
        : "Check the equipment list.";
    $("guideStepTwoTitle").textContent = isAdmin ? "Check the Details" : "Send a Request";
    $("guideStepTwoDescription").textContent = isAdmin
        ? "Review the purpose and borrowing dates."
        : "Enter your dates and purpose.";
    $("guideStepThreeTitle").textContent = isAdmin ? "Make a Decision" : "Check Your Status";
    $("guideStepThreeDescription").textContent = isAdmin
        ? "Approve or reject pending requests."
        : "Track your request in My Requests.";
    $("requestsTitle").textContent = isAdmin ? "Borrowing Requests" : "My Requests";
    $("requestsDescription").textContent = isAdmin
        ? "Review each student's request and approve or reject pending items."
        : "View the status of your borrowing requests.";
    $("profileAccountType").textContent = isAdmin ? "Administrator Account" : "Student Account";
    $("equipmentPageDescription").textContent = isAdmin
        ? "Add, edit, delete, or restore equipment directly from this list."
        : "View equipment registered in the system.";
    $("requestStatusFilter").value = "pending";
}

async function openApp() {
    $("authScreen").hidden = true;
    $("appScreen").hidden = false;

    setRoleViews();
    renderProfile();
    await refreshData();
    showPage("dashboard");
}

$("signOut").addEventListener("click", () => {
    signOut();
});

async function signOut() {
    const signOutButton = $("signOut");
    signOutButton.disabled = true;

    try {
        await authRequest("logout", {});
        currentUser = null;
        equipment = [];
        adminEquipment = [];
        requests = [];
        managedUsers = [];
        resetEquipmentForm();
        resetUserEditForm();
        closeModal();
        $("appScreen").hidden = true;
        $("authScreen").hidden = false;
        $("authForm").reset();
        setMode("login");
        renderEquipment();
        renderRequests();
        toast("You have signed out.");
    } catch (error) {
        toast(error.message);
    } finally {
        signOutButton.disabled = false;
    }
}

function showPage(name) {
    const pageId = name.replace(/-([a-z])/g, (_, letter) => letter.toUpperCase()) + "Page";
    const target = $(pageId);
    const isAdmin = currentUser && currentUser.role === "admin";

    if (
        !target ||
        (["users", "borrowed"].includes(name) && !isAdmin)
    ) {
        return;
    }

    document.querySelectorAll(".page").forEach(page => {
        page.classList.remove("active");
    });

    target.classList.add("active");

    document.querySelectorAll(".nav").forEach(button => {
        button.classList.toggle("active", button.dataset.page === name && !button.hidden);
    });

    $("search").value = "";

    renderEquipment();
    renderRequests();
    renderBorrowedList();
    renderAdminEquipment();
    renderUsers();
    updateStats();

    window.scrollTo({
        top: 0,
        behavior: "smooth"
    });
}

function showSearchPage() {
    document.querySelectorAll(".page").forEach(page => {
        page.classList.remove("active");
    });

    $("equipmentPage").classList.add("active");

    document.querySelectorAll(".nav").forEach(button => {
        button.classList.toggle("active", button.dataset.page === "equipment");
    });
}

document.querySelectorAll("[data-page]").forEach(button => {
    button.addEventListener("click", () => {
        showPage(button.dataset.page);
    });
});

function dateString(date) {
    return (
        date.getFullYear() +
        "-" +
        String(date.getMonth() + 1).padStart(2, "0") +
        "-" +
        String(date.getDate()).padStart(2, "0")
    );
}

async function loadCollection(path) {
    const records = [];
    let page = 1;
    let lastPage = 1;

    do {
        const response = await apiRequest(`${path}?page=${page}`);

        if (!Array.isArray(response.data) || !response.meta) {
            throw new Error("The server returned an invalid list of records.");
        }

        records.push(...response.data);
        lastPage = response.meta.last_page;
        page += 1;
    } while (page <= lastPage);

    return records;
}

async function refreshData() {
    if (!currentUser) {
        return;
    }

    const requestPath = currentUser.role === "admin"
        ? "/api/admin/requests"
        : "/api/requests";
    const isAdmin = currentUser.role === "admin";
    const [equipmentRecords, requestRecords, adminEquipmentRecords, userRecords] = await Promise.all([
        loadCollection("/api/equipment"),
        loadCollection(requestPath),
        isAdmin ? loadCollection("/api/admin/equipment") : Promise.resolve([]),
        isAdmin ? loadCollection("/api/admin/users") : Promise.resolve([])
    ]);

    equipment = equipmentRecords;
    requests = requestRecords;
    adminEquipment = adminEquipmentRecords;
    managedUsers = userRecords;

    renderEquipment();
    renderRequests();
    renderBorrowedList();
    renderAdminEquipment();
    renderUsers();
    updateStats();
}

function effectiveStatus(request) {
    if (request.status === "approved" && request.is_overdue) {
        return "overdue";
    }

    return request.status;
}

function statusText(status) {
    return status.charAt(0).toUpperCase() + status.slice(1);
}

function card(item, canBorrow) {
    const element = document.createElement("article");
    element.className = "equipment-card";

    const image = document.createElement("div");
    image.className = "equipment-image";

    const icon = document.createElement("span");
    icon.className = "equipment-emoji";
    icon.textContent = item.icon || "▤";
    image.append(icon);

    const name = document.createElement("h3");
    name.textContent = item.name;

    const category = document.createElement("p");
    category.className = "category";
    category.textContent = item.category;

    const isAvailable = item.available;

    const status = document.createElement("div");
    status.className = "availability";

    if (!isAvailable) {
        status.classList.add("unavailable");
    }

    const dot = document.createElement("span");
    dot.className = "dot";

    const statusTextElement = document.createElement("span");
    statusTextElement.textContent = isAvailable
        ? `${item.available_quantity} of ${item.quantity} available`
        : "No units available";

    status.append(dot, statusTextElement);
    element.append(image, name, category, status);

    if (canBorrow) {
        const button = document.createElement("button");
        button.className = "primary";
        button.type = "button";
        button.disabled = !isAvailable;
        button.textContent = isAvailable ? "Borrow →" : "Unavailable";

        if (isAvailable) {
            button.addEventListener("click", () => {
                openModal(item);
            });
        }

        element.append(button);
    }

    return element;
}

function renderEquipment() {
    const query = $("search").value.trim().toLowerCase();
    const canBorrow = currentUser && currentUser.role === "user";
    const list = equipment.filter(item => item.is_active && (
        item.name.toLowerCase().includes(query) ||
        item.category.toLowerCase().includes(query)
    ));

    $("equipmentGrid").replaceChildren();

    if (!list.length) {
        const empty = document.createElement("p");
        empty.className = "empty";
        empty.textContent = "No equipment matches your search.";

        $("equipmentGrid").append(empty);
        return;
    }

    list.forEach(item => {
        $("equipmentGrid").append(card(item, canBorrow));
    });
}

function resetEquipmentForm() {
    $("equipmentForm").reset();
    $("equipmentId").value = "";
    $("equipmentStatus").value = "true";
    $("equipmentQuantity").value = "5";
    $("equipmentSave").textContent = "Add Equipment";
    $("equipmentCancel").hidden = true;
}

function editEquipment(item) {
    $("equipmentId").value = item.id;
    $("equipmentName").value = item.name;
    $("equipmentCategory").value = item.category;
    $("equipmentIcon").value = item.icon || "";
    $("equipmentStatus").value = String(item.is_active);
    $("equipmentQuantity").value = item.quantity;
    $("equipmentSave").textContent = "Save Changes";
    $("equipmentCancel").hidden = false;
    $("equipmentName").focus();
}

function renderAdminEquipment() {
    const body = $("adminEquipmentRows");
    const query = $("search").value.trim().toLowerCase();
    const visibleEquipment = adminEquipment.filter(item =>
        item.name.toLowerCase().includes(query) ||
        item.category.toLowerCase().includes(query)
    );
    body.replaceChildren();

    if (!visibleEquipment.length) {
        const row = document.createElement("tr");
        const cell = document.createElement("td");
        cell.colSpan = 6;
        cell.className = "empty-row";
        cell.textContent = adminEquipment.length
            ? "No equipment matches your search."
            : "No equipment has been added.";
        row.append(cell);
        body.append(row);
        return;
    }

    visibleEquipment.forEach(item => {
        const row = document.createElement("tr");
        addCell(row, item.name);
        addCell(row, item.category);
        addCell(row, `${item.available_quantity} / ${item.quantity}`);

        const statusCell = document.createElement("td");
        const badge = document.createElement("span");
        badge.className = "badge " + (item.is_active ? "approved-badge" : "rejected-badge");
        badge.textContent = item.is_active ? "Active" : "Inactive";
        statusCell.append(badge);
        row.append(statusCell);

        addCell(row, item.available ? "Available" : "Borrowed / unavailable");

        const actionCell = document.createElement("td");
        const actions = document.createElement("div");
        actions.className = "request-actions";

        const edit = document.createElement("button");
        edit.className = "primary request-action";
        edit.type = "button";
        edit.textContent = "Edit";
        edit.addEventListener("click", () => editEquipment(item));

        const toggle = document.createElement("button");
        toggle.className = item.is_active ? "cancel request-action" : "primary request-action";
        toggle.type = "button";
        toggle.textContent = item.is_active ? "Delete" : "Restore";
        toggle.addEventListener("click", () => toggleEquipment(item));

        actions.append(edit, toggle);
        actionCell.append(actions);
        row.append(actionCell);
        body.append(row);
    });
}

async function toggleEquipment(item) {
    const activate = !item.is_active;

    if (!activate && !confirm(`Remove ${item.name} from the active equipment list?`)) {
        return;
    }

    try {
        if (activate) {
            await apiRequest(`/api/admin/equipment/${item.id}`, {
                method: "PATCH",
                payload: { is_active: true }
            });
        } else {
            await apiRequest(`/api/admin/equipment/${item.id}`, { method: "DELETE" });
        }

        await refreshData();
        toast(activate ? "Equipment restored." : "Equipment removed from the active list.");
    } catch (error) {
        toast(error.message);
    }
}

$("equipmentForm").addEventListener("submit", async event => {
    event.preventDefault();

    const id = $("equipmentId").value;
    const payload = {
        name: $("equipmentName").value.trim(),
        category: $("equipmentCategory").value.trim(),
        icon: $("equipmentIcon").value.trim() || null,
        quantity: Number($("equipmentQuantity").value),
        is_active: $("equipmentStatus").value === "true"
    };
    const saveButton = $("equipmentSave");
    saveButton.disabled = true;

    try {
        await apiRequest(id ? `/api/admin/equipment/${id}` : "/api/admin/equipment", {
            method: id ? "PATCH" : "POST",
            payload
        });
        resetEquipmentForm();
        await refreshData();
        toast(id ? "Equipment updated." : "Equipment added.");
    } catch (error) {
        toast(error.message);
    } finally {
        saveButton.disabled = false;
    }
});

$("equipmentCancel").addEventListener("click", resetEquipmentForm);

function resetUserEditForm() {
    $("userEditForm").reset();
    $("userEditForm").hidden = true;
    $("userEditId").value = "";
    $("userEditRole").disabled = false;
}

function editUser(user) {
    $("userEditId").value = user.id;
    $("userEditName").value = user.name;
    $("userEditEmail").value = user.email;
    $("userEditRole").value = user.role;
    $("userEditRole").disabled = user.id === currentUser.id;
    $("userEditForm").hidden = false;
    $("userEditName").focus();
}

function renderUsers() {
    const body = $("userRows");
    body.replaceChildren();

    if (!managedUsers.length) {
        const row = document.createElement("tr");
        const cell = document.createElement("td");
        cell.colSpan = 5;
        cell.className = "empty-row";
        cell.textContent = "No user accounts found.";
        row.append(cell);
        body.append(row);
        return;
    }

    managedUsers.forEach(user => {
        const row = document.createElement("tr");
        addCell(row, user.name);
        addCell(row, user.email);
        addCell(row, user.role === "admin" ? "Administrator" : "User");
        addCell(row, fmt(user.created_at));

        const actionCell = document.createElement("td");
        const actions = document.createElement("div");
        actions.className = "request-actions";

        const edit = document.createElement("button");
        edit.className = "primary request-action";
        edit.type = "button";
        edit.textContent = "Edit";
        edit.addEventListener("click", () => editUser(user));

        const remove = document.createElement("button");
        remove.className = "cancel request-action";
        remove.type = "button";
        remove.textContent = "Delete";
        remove.disabled = user.id === currentUser.id;
        remove.addEventListener("click", () => deleteUser(user));

        actions.append(edit, remove);
        actionCell.append(actions);
        row.append(actionCell);
        body.append(row);
    });
}

$("userEditForm").addEventListener("submit", async event => {
    event.preventDefault();

    const id = $("userEditId").value;
    const payload = {
        name: $("userEditName").value.trim(),
        email: $("userEditEmail").value.trim(),
        role: $("userEditRole").value
    };
    const saveButton = $("userEditForm").querySelector('button[type="submit"]');
    saveButton.disabled = true;

    try {
        const response = await apiRequest(`/api/admin/users/${id}`, {
            method: "PATCH",
            payload
        });

        if (currentUser.id === response.data.id) {
            setAuthenticatedProfile(response.data);
            renderProfile();
        }

        resetUserEditForm();
        await refreshData();
        toast("Account updated.");
    } catch (error) {
        toast(error.message);
    } finally {
        saveButton.disabled = false;
    }
});

$("userEditCancel").addEventListener("click", resetUserEditForm);

async function deleteUser(user) {
    if (user.id === currentUser.id) {
        return toast("You cannot delete your own account.");
    }

    if (!confirm(`Deactivate ${user.name}'s account? Borrowing history will be kept.`)) {
        return;
    }

    try {
        await apiRequest(`/api/admin/users/${user.id}`, { method: "DELETE" });
        if ($("userEditId").value === String(user.id)) {
            resetUserEditForm();
        }
        await refreshData();
        toast("Account deactivated.");
    } catch (error) {
        toast(error.message);
    }
}

$("search").addEventListener("input", () => {
    renderEquipment();

    if ($("search").value.trim()) {
        showSearchPage();
    }
});

$("clearSearch").addEventListener("click", () => {
    $("search").value = "";
    renderEquipment();
    $("search").focus();
});

function openModal(item) {
    if (!currentUser || currentUser.role !== "user") {
        return;
    }

    if (!item.available) {
        return toast("This equipment is currently unavailable.");
    }

    $("borrowForm").reset();
    $("selectedItem").value = item.name;
    $("borrowQuantity").max = item.available_quantity;
    $("borrowQuantity").value = "1";

    const today = dateString(new Date());
    $("borrowDate").min = today;
    $("returnDate").min = today;
    $("borrowDate").value = today;

    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    $("returnDate").value = dateString(tomorrow);

    $("modal").classList.add("show");
    document.body.style.overflow = "hidden";
}

function closeModal() {
    $("modal").classList.remove("show");
    document.body.style.overflow = "";
    $("borrowForm").reset();
}

$("closeModal").addEventListener("click", closeModal);

$("modal").addEventListener("click", event => {
    if (event.target === $("modal")) {
        closeModal();
    }
});

document.addEventListener("keydown", event => {
    if (event.key === "Escape") {
        closeModal();
    }
});

$("borrowDate").addEventListener("change", () => {
    $("returnDate").min = $("borrowDate").value;

    if ($("returnDate").value < $("borrowDate").value) {
        $("returnDate").value = $("borrowDate").value;
    }
});

$("borrowForm").addEventListener("submit", async event => {
    event.preventDefault();

    const item = equipment.find(entry => entry.name === $("selectedItem").value);
    const quantity = Number($("borrowQuantity").value);
    const borrowDate = $("borrowDate").value;
    const returnDate = $("returnDate").value;
    const purpose = $("purpose").value.trim();
    const submitButton = $("borrowForm").querySelector("button[type=submit]");

    if (!currentUser || currentUser.role !== "user") {
        return toast("Only students can submit borrowing requests.");
    }

    if (!item || !item.available) {
        return toast("This equipment is currently unavailable.");
    }

    if (!Number.isInteger(quantity) || quantity < 1 || quantity > item.available_quantity) {
        return toast(`Choose a quantity from 1 to ${item.available_quantity}.`);
    }

    if (!borrowDate || !returnDate || !purpose) {
        return toast("Please fill in all fields.");
    }

    if (returnDate < borrowDate) {
        return toast("Return date cannot be before the borrow date.");
    }

    submitButton.disabled = true;

    try {
        await apiRequest("/api/requests", {
            method: "POST",
            payload: {
                equipment_id: item.id,
                quantity,
                borrow_date: borrowDate,
                return_date: returnDate,
                purpose
            }
        });

        closeModal();
        await refreshData();
        showPage("requests");
        toast("Your borrowing request has been submitted.");
    } catch (error) {
        toast(error.message);
    } finally {
        submitButton.disabled = false;
    }
});

function fmt(value) {
    if (!value) {
        return "—";
    }

    const datePart = value.slice(0, 10);
    const date = new Date(datePart + "T00:00:00");

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleDateString("en-PH", {
        month: "short",
        day: "numeric",
        year: "numeric"
    });
}

function addCell(row, value, className = "") {
    const cell = document.createElement("td");
    cell.textContent = value || "—";

    if (className) {
        cell.className = className;
    }

    row.append(cell);
    return cell;
}

function renderRequests() {
    const isAdmin = currentUser && currentUser.role === "admin";
    const filter = isAdmin ? $("requestStatusFilter").value : "all";
    const visibleRequests = filter === "all"
        ? requests
        : requests.filter(request => request.status === filter);
    const headings = isAdmin
        ? ["Equipment", "Requested By", "Borrow Date", "Return Date", "Purpose", "Requested At", "Status", "Action"]
        : ["Equipment", "Borrow Date", "Return Date", "Requested At", "Status", "Action"];

    $("requestTableHead").replaceChildren();
    headings.forEach(heading => {
        const cell = document.createElement("th");
        cell.textContent = heading;
        $("requestTableHead").append(cell);
    });

    $("allLabel").textContent = "All Requests";
    $("pendingLabel").textContent = isAdmin ? "Pending Review" : "Pending";
    $("approvedLabel").textContent = "Approved";
    $("allCount").textContent = requests.length;
    $("pendingCount").textContent = requests.filter(request => request.status === "pending").length;
    $("approvedCount").textContent = requests.filter(request => request.status === "approved").length;
    $("requestRows").replaceChildren();

    if (!visibleRequests.length) {
        const row = document.createElement("tr");
        const cell = document.createElement("td");

        cell.colSpan = headings.length;
        cell.className = "empty-row";
        cell.textContent = isAdmin
            ? filter === "pending"
                ? "There are no pending requests to review."
                : "No requests found for this filter."
            : "You have no borrowing requests yet.";

        row.append(cell);
        $("requestRows").append(row);
        return;
    }

    visibleRequests.forEach(request => {
        const row = document.createElement("tr");
        const status = effectiveStatus(request);

        addCell(
            row,
            request.quantity > 1 ? `${request.equipment.name} × ${request.quantity}` : request.equipment.name
        );

        if (isAdmin) {
            const borrower = request.borrower || {};
            addCell(
                row,
                `${borrower.name || "Unknown"}${borrower.email ? "\n" + borrower.email : ""}`,
                "request-person"
            );
            addCell(row, fmt(request.borrow_date));
            addCell(row, fmt(request.return_date));
            addCell(row, request.purpose, "request-purpose");
            addCell(row, fmt(request.requested_at));
        } else {
            addCell(row, fmt(request.borrow_date));
            addCell(row, fmt(request.return_date));
            addCell(row, fmt(request.requested_at));
        }

        const statusCell = document.createElement("td");
        const badge = document.createElement("span");
        badge.className = "badge " + (
            {
                pending: "pending-badge",
                approved: "approved-badge",
                rejected: "rejected-badge",
                returned: "returned-badge",
                overdue: "overdue-badge"
            }[status] || "pending-badge"
        );
        badge.textContent = statusText(status);
        statusCell.append(badge);
        row.append(statusCell);

        const actionCell = document.createElement("td");

        if (isAdmin && request.status === "pending") {
            const actions = document.createElement("div");
            actions.className = "request-actions";

            const approve = document.createElement("button");
            approve.className = "primary request-action";
            approve.type = "button";
            approve.textContent = "Approve";
            approve.addEventListener("click", () => updateRequestStatus(request, "approved", approve));

            const reject = document.createElement("button");
            reject.className = "cancel request-action";
            reject.type = "button";
            reject.textContent = "Reject";
            reject.addEventListener("click", () => updateRequestStatus(request, "rejected", reject));

            actions.append(approve, reject);
            actionCell.append(actions);
        } else if (!isAdmin && request.status === "pending") {
            const button = document.createElement("button");
            button.className = "cancel";
            button.type = "button";
            button.textContent = "Cancel";
            button.addEventListener("click", () => cancelRequest(request));
            actionCell.append(button);
        } else if (!isAdmin && request.status === "approved") {
            const button = document.createElement("button");
            button.className = "primary request-action";
            button.type = "button";
            button.textContent = "Mark Returned";
            button.addEventListener("click", () => returnRequest(request, button));
            actionCell.append(button);
        } else {
            actionCell.textContent = "—";
        }

        row.append(actionCell);
        $("requestRows").append(row);
    });
}

function renderBorrowedList() {
    const history = requests
        .filter(request => ["approved", "returned"].includes(request.status))
        .sort((left, right) => right.borrow_date.localeCompare(left.borrow_date));
    const summaryRows = $("borrowerSummaryRows");
    const historyRows = $("borrowedHistoryRows");
    const borrowers = new Map();
    const currentlyBorrowed = history
        .filter(request => request.status === "approved")
        .reduce((total, request) => total + request.quantity, 0);
    const returned = history
        .filter(request => request.status === "returned")
        .reduce((total, request) => total + request.quantity, 0);

    history.forEach(request => {
        const borrower = request.borrower || {};
        const key = borrower.id || `deleted-${borrower.name || "unknown"}`;

        if (!borrowers.has(key)) {
            borrowers.set(key, {
                name: borrower.name || "Deleted account",
                email: borrower.email || "",
                total: 0,
                active: 0,
                returned: 0
            });
        }

        const summary = borrowers.get(key);
        summary.total += request.quantity;
        if (request.status === "approved") {
            summary.active += request.quantity;
        } else {
            summary.returned += request.quantity;
        }
    });

    $("borrowerCount").textContent = borrowers.size;
    $("activeBorrowCount").textContent = currentlyBorrowed;
    $("returnedBorrowCount").textContent = returned;
    summaryRows.replaceChildren();
    historyRows.replaceChildren();

    const summaries = Array.from(borrowers.values())
        .sort((left, right) => right.total - left.total || left.name.localeCompare(right.name));

    if (!summaries.length) {
        const row = document.createElement("tr");
        const cell = document.createElement("td");
        cell.colSpan = 4;
        cell.className = "empty-row";
        cell.textContent = "No borrowing history is available.";
        row.append(cell);
        summaryRows.append(row);
    } else {
        summaries.forEach(summary => {
            const row = document.createElement("tr");
            addCell(row, `${summary.name}${summary.email ? "\n" + summary.email : ""}`, "request-person");
            addCell(row, String(summary.total));
            addCell(row, String(summary.active));
            addCell(row, String(summary.returned));
            summaryRows.append(row);
        });
    }

    if (!history.length) {
        const row = document.createElement("tr");
        const cell = document.createElement("td");
        cell.colSpan = 7;
        cell.className = "empty-row";
        cell.textContent = "No borrowed or returned items yet.";
        row.append(cell);
        historyRows.append(row);
        return;
    }

    history.forEach(request => {
        const row = document.createElement("tr");
        const borrower = request.borrower || {};
        addCell(
            row,
            `${borrower.name || "Deleted account"}${borrower.email ? "\n" + borrower.email : ""}`,
            "request-person"
        );
        addCell(row, request.equipment.name);
        addCell(row, String(request.quantity));
        addCell(row, fmt(request.borrow_date));
        addCell(row, fmt(request.return_date));
        addCell(row, request.returned_at ? fmt(request.returned_at) : "Not returned");

        const statusCell = document.createElement("td");
        const status = effectiveStatus(request);
        const badge = document.createElement("span");
        badge.className = "badge " + (
            {
                approved: "approved-badge",
                returned: "returned-badge",
                overdue: "overdue-badge"
            }[status] || "pending-badge"
        );
        badge.textContent = status === "approved" ? "Borrowed" : statusText(status);
        statusCell.append(badge);
        row.append(statusCell);
        historyRows.append(row);
    });
}

async function updateRequestStatus(request, status, button) {
    button.disabled = true;

    try {
        await apiRequest(`/api/admin/requests/${request.id}/status`, {
            method: "PATCH",
            payload: { status }
        });
        await refreshData();
        toast(status === "approved" ? "Request approved." : "Request rejected.");
    } catch (error) {
        toast(error.message);
    } finally {
        button.disabled = false;
    }
}

async function cancelRequest(request) {
    if (!confirm(`Cancel your request for ${request.equipment.name}?`)) {
        return;
    }

    try {
        await apiRequest(`/api/requests/${request.id}`, { method: "DELETE" });
        await refreshData();
        toast("Request cancelled.");
    } catch (error) {
        toast(error.message);
    }
}

async function returnRequest(request, button) {
    button.disabled = true;

    try {
        await apiRequest(`/api/requests/${request.id}/return`, { method: "POST" });
        await refreshData();
        toast("Equipment marked as returned.");
    } catch (error) {
        toast(error.message);
    } finally {
        button.disabled = false;
    }
}

$("requestStatusFilter").addEventListener("change", renderRequests);

function updateStats() {
    $("total").textContent = equipment.length;

    $("borrowed").textContent = requests.filter(request =>
        ["approved", "overdue"].includes(effectiveStatus(request))
    ).length;

    $("pending").textContent = requests.filter(request =>
        request.status === "pending"
    ).length;

    $("overdue").textContent = requests.filter(request =>
        effectiveStatus(request) === "overdue"
    ).length;
}

function renderProfile() {
    const name = profile.name || "Student";

    $("greeting").textContent = "Hello, " + name;
    $("sidebarAvatar").textContent = name.charAt(0).toUpperCase();
    $("profileDisplay").textContent = name;
    $("profileAvatar").textContent = name.charAt(0).toUpperCase();
    $("fullName").value = profile.name || "";
    $("studentNumber").value = profile.studentNumber || "";
    $("studentEmail").value = profile.email || "";
}

$("profileForm").addEventListener("submit", async event => {
    event.preventDefault();

    const submitButton = $("profileForm").querySelector('button[type="submit"]');
    submitButton.disabled = true;

    try {
        const response = await apiRequest("/api/auth/profile", {
            method: "PATCH",
            payload: {
                name: $("fullName").value.trim(),
                email: $("studentEmail").value.trim(),
                student_number: $("studentNumber").value.trim() || null
            }
        });

        setAuthenticatedProfile(response.user);
        renderProfile();
        toast("Profile updated.");
    } catch (error) {
        toast(error.message);
    } finally {
        submitButton.disabled = false;
    }
});

function init() {
    setMode("login");
    renderProfile();
    renderEquipment();
    renderRequests();
    updateStats();

    const today = dateString(new Date());
    $("borrowDate").min = today;
    $("returnDate").min = today;
}

init();
restoreSession();
