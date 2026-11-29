// Edit Profile: the big picture changes at once when you choose a photo
// or switch on "Remove my photo".

(function () {
    "use strict";

    var input = document.querySelector("[data-avatar-preview]");
    var box = document.querySelector(".avatar-big");

    if (!input || !box) {
        return;
    }

    var image = box.querySelector(".avatar-img");
    var initial = box.querySelector(".avatar-initial");
    var note = document.querySelector(".photo-note");
    var remove = document.querySelector("[data-remove-photo]");
    var original = image.getAttribute("data-original") || "";
    var objectUrl = null;
    var TYPES = ["image/jpeg", "image/png", "image/webp"];
    var MAX = 2 * 1024 * 1024;
    var defaultNote = note ? note.textContent : "";

    function show(src) {
        if (src) {
            image.src = src;
            image.hidden = false;
            initial.hidden = true;
        } else {
            image.removeAttribute("src");
            image.hidden = true;
            initial.hidden = false;
        }
    }

    function say(text, bad) {
        if (note) {
            note.textContent = text;
            note.classList.toggle("bad", !!bad);
        }
    }

    function freeUrl() {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
    }

    input.addEventListener("change", function () {
        var file = input.files && input.files[0];

        freeUrl();

        if (!file) {
            show(remove && remove.checked ? "" : original);
            say(defaultNote, false);
            return;
        }

        if (TYPES.indexOf(file.type) === -1) {
            input.value = "";
            show(remove && remove.checked ? "" : original);
            say("Please choose a JPG, PNG or WEBP image.", true);
            return;
        }

        if (file.size > MAX) {
            input.value = "";
            show(remove && remove.checked ? "" : original);
            say("This photo is too big. The limit is 2 MB.", true);
            return;
        }

        objectUrl = URL.createObjectURL(file);
        show(objectUrl);
        say(file.name + " (" + Math.round(file.size / 1024) + " KB)", false);

        // A new photo replaces the old one, so "remove" is not needed
        if (remove) {
            remove.checked = false;
        }
    });

    if (remove) {
        remove.addEventListener("change", function () {
            if (remove.checked) {
                input.value = "";
                freeUrl();
                show("");
                say("Your photo will be removed when you save.", false);
            } else {
                show(original);
                say(defaultNote, false);
            }
        });
    }
})();