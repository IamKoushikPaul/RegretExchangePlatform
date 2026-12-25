// Feed: write posts, like, comment, save, share, endless scrolling
(function () {
    "use strict";

    var API = "feed_api.php";
    var list = document.getElementById("fd-list");

    if (!list) {
        return;
    }

    // ---------- Small helpers ----------
    function send(action, data, onDone) {
        var form = data instanceof FormData ? data : new FormData();

        if (!(data instanceof FormData)) {
            Object.keys(data || {}).forEach(function (k) { form.append(k, data[k]); });
        }

        form.append("action", action);
        form.append("csrf_token", window.FEED_CSRF);

        fetch(API, {
            method: "POST",
            body: form,
            headers: { "X-Requested-With": "XMLHttpRequest" },
            credentials: "same-origin"
        })
            .then(function (r) { return r.json().catch(function () { return { ok: false, message: "Unexpected answer from the server." }; }); })
            .then(function (json) {
                if (json.login) { window.location.href = "login.php"; return; }
                onDone(json);
            })
            .catch(function () { onDone({ ok: false, message: "Network problem. Please try again." }); });
    }

    var toastTimer;
    function toast(text) {
        var el = document.getElementById("fd-toast");

        if (!el) {
            el = document.createElement("div");
            el.id = "fd-toast";
            el.className = "fd-toast";
            el.setAttribute("role", "status");
            document.body.appendChild(el);
        }

        el.textContent = text;
        el.classList.add("show");
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { el.classList.remove("show"); }, 2400);
    }

    function plural(n, one, many) { return n === 1 ? one : many; }

    function updateEmpty() {
        var empty = document.getElementById("fd-empty");
        if (empty) { empty.hidden = list.children.length > 0; }
    }

    // ================= Write a post =================
    var form = document.getElementById("fd-composer");

    if (form) {
        var caption = document.getElementById("fd-caption");
        var counter = document.getElementById("fd-count");
        var errorBox = document.getElementById("fd-error");
        var submit = document.getElementById("fd-submit");

        // feeling / short thought
        var feelingBtn = document.getElementById("fd-feeling-btn");
        var moodPanel = document.getElementById("fd-mood-panel");
        var moodCard = document.getElementById("fd-mood-card");
        var moodEmoji = document.getElementById("fd-mood-emoji");
        var moodText = document.getElementById("fd-mood-text");
        var moodInput = document.getElementById("fd-mood-input");
        var bgInput = document.getElementById("fd-bg-input");
        var SHORT_MAX = 280;
        var shortMode = false;

        // photo (only when the page has the photo controls)
        var file = document.getElementById("fd-file");
        var preview = document.getElementById("fd-preview");
        var objectUrl = null;

        function showError(text) {
            errorBox.textContent = text;
            errorBox.hidden = !text;
        }

        function limit() { return shortMode ? SHORT_MAX : 2000; }

        function grow() {
            caption.maxLength = limit();
            caption.style.height = "auto";
            caption.style.height = Math.min(caption.scrollHeight, 260) + "px";
            counter.textContent = caption.value.length + " / " + limit();
            moodText.textContent = caption.value.trim() || "Your short thought will look like this";
        }

        caption.addEventListener("input", grow);

        // ----- Feeling button -----
        function setShortMode(on) {
            shortMode = on;
            moodPanel.hidden = !on;
            feelingBtn.classList.toggle("on", on);
            feelingBtn.setAttribute("aria-pressed", on ? "true" : "false");
            caption.placeholder = on ? "Share a short thought…" : caption.dataset.hello;

            if (on) {
                if (caption.value.length > SHORT_MAX) { caption.value = caption.value.slice(0, SHORT_MAX); }
                if (!bgInput.value) { bgInput.value = "violet"; }
                if (file && file.files[0]) { clearPhoto(); }
            } else {
                moodInput.value = "";
                bgInput.value = "";
                moodEmoji.textContent = "💭";
                moodPanel.querySelectorAll("#fd-mood button").forEach(function (x) { x.classList.remove("on"); });
            }

            grow();
        }

        feelingBtn.addEventListener("click", function () { setShortMode(!shortMode); });

        document.getElementById("fd-mood").addEventListener("click", function (e) {
            var b = e.target.closest("button");
            if (!b) { return; }

            var already = b.classList.contains("on");
            this.querySelectorAll("button").forEach(function (x) { x.classList.remove("on"); });

            if (already) {
                moodInput.value = "";
                moodEmoji.textContent = "💭";
            } else {
                b.classList.add("on");
                moodInput.value = b.dataset.v;
                moodEmoji.textContent = b.dataset.emoji;
            }
        });

        document.getElementById("fd-bg").addEventListener("click", function (e) {
            var b = e.target.closest("button");
            if (!b) { return; }

            this.querySelectorAll("button").forEach(function (x) { x.classList.toggle("on", x === b); });
            bgInput.value = b.dataset.v;
            moodCard.className = "fd-mood-card bg-" + b.dataset.v;
        });

        // ----- Photo (off by default on the server) -----
        function clearPhoto() {
            if (!file) { return; }

            file.value = "";
            document.getElementById("fd-overlay-text").value = "";
            document.getElementById("fd-preview-overlay").querySelector("span").textContent = "";
            document.getElementById("fd-preview-overlay").style.display = "none";
            preview.hidden = true;

            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
            document.getElementById("fd-preview-img").removeAttribute("src");
        }

        if (file) {
            var previewImg = document.getElementById("fd-preview-img");
            var overlay = document.getElementById("fd-preview-overlay");
            var overlayText = document.getElementById("fd-overlay-text");
            var posInput = document.getElementById("fd-pos-input");
            var styleInput = document.getElementById("fd-style-input");

            file.addEventListener("change", function () {
                var f = file.files[0];
                showError("");

                if (!f) { clearPhoto(); return; }

                if (["image/jpeg", "image/png", "image/webp"].indexOf(f.type) === -1) {
                    showError("Please choose a JPG, PNG or WEBP image.");
                    clearPhoto();
                    return;
                }

                if (f.size > 5 * 1024 * 1024) {
                    showError("The image must be 5 MB or smaller.");
                    clearPhoto();
                    return;
                }

                if (shortMode) { setShortMode(false); }

                if (objectUrl) { URL.revokeObjectURL(objectUrl); }
                objectUrl = URL.createObjectURL(f);
                previewImg.src = objectUrl;
                preview.hidden = false;
                overlay.style.display = overlayText.value.trim() ? "" : "none";
            });

            document.getElementById("fd-remove").addEventListener("click", clearPhoto);

            overlay.style.display = "none";

            overlayText.addEventListener("input", function () {
                var v = overlayText.value;
                overlay.querySelector("span").textContent = v;
                overlay.style.display = v.trim() ? "" : "none";
            });

            var chooser = function (boxId) {
                document.getElementById(boxId).addEventListener("click", function (e) {
                    var b = e.target.closest("button");
                    if (!b) { return; }

                    this.querySelectorAll("button").forEach(function (x) { x.classList.toggle("on", x === b); });
                    (boxId === "fd-pos" ? posInput : styleInput).value = b.dataset.v;
                    overlay.className = "fd-overlay pos-" + posInput.value + " st-" + styleInput.value;
                });
            };

            chooser("fd-pos");
            chooser("fd-style");
        }

        form.addEventListener("submit", function (e) {
            e.preventDefault();
            showError("");

            var hasPhoto = !!(file && file.files[0]);

            if (!caption.value.trim() && !hasPhoto) {
                showError("Write something first.");
                return;
            }

            submit.disabled = true;
            submit.textContent = "Posting…";

            var data = new FormData(form);
            data.delete("csrf_token"); // send() adds it again

            send("post", data, function (json) {
                submit.disabled = false;
                submit.textContent = "Post";

                if (!json.ok) { showError(json.message || "Could not post."); return; }

                var holder = document.createElement("div");
                holder.innerHTML = json.html.trim();
                var card = holder.firstElementChild;

                if (card) {
                    card.classList.add("fd-new");
                    list.insertBefore(card, list.firstChild);
                }

                caption.value = "";
                clearPhoto();
                setShortMode(false);
                grow();
                updateEmpty();
                toast("Posted!");
            });
        });

        grow();
    }

    // ================= Post actions (like, comment, save, share, delete) =================
    function buildComment(c) {
        var row = document.createElement("div");
        row.className = "fd-comment";
        row.dataset.id = c.id;

        var av;
        if (c.avatar) {
            av = document.createElement("img");
            av.src = c.avatar;
            av.alt = c.name;
            av.className = "fd-avatar sm";
        } else {
            av = document.createElement("span");
            av.className = "fd-avatar sm initial";
            av.textContent = c.initial;
        }

        var body = document.createElement("div");
        body.className = "fd-comment-body";

        var bubble = document.createElement("div");
        bubble.className = "fd-bubble";

        var who = document.createElement("strong");
        who.textContent = c.name;

        var text = document.createElement("p");
        text.textContent = c.text;

        bubble.appendChild(who);
        bubble.appendChild(text);

        var meta = document.createElement("div");
        meta.className = "fd-comment-meta";

        var ago = document.createElement("span");
        ago.textContent = c.ago;
        meta.appendChild(ago);

        if (c.canDelete) {
            var del = document.createElement("button");
            del.type = "button";
            del.className = "fd-comment-del";
            del.textContent = "Delete";
            meta.appendChild(del);
        }

        body.appendChild(bubble);
        body.appendChild(meta);
        row.appendChild(av);
        row.appendChild(body);

        return row;
    }

    function setCommentCount(post, n) {
        post.querySelector(".fd-comment-count").textContent = n;
        post.querySelector(".fd-comment-word").textContent = plural(n, "comment", "comments");
    }

    function openComments(post) {
        var box = post.querySelector(".fd-comments");
        var listBox = box.querySelector(".fd-comment-list");

        if (!box.hidden) {
            box.hidden = true;
            return;
        }

        box.hidden = false;
        box.querySelector(".fd-comment-input").focus({ preventScroll: true });

        if (box.dataset.loaded) { return; }

        listBox.textContent = "Loading…";

        fetch(API + "?action=comments&post_id=" + post.dataset.id, {
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                listBox.textContent = "";

                if (!json.ok) { listBox.textContent = json.message || "Could not load comments."; return; }

                box.dataset.loaded = "1";
                json.comments.forEach(function (c) { listBox.appendChild(buildComment(c)); });

                if (!json.comments.length) {
                    var none = document.createElement("p");
                    none.className = "fd-no-comments";
                    none.textContent = "No comments yet. Be the first!";
                    listBox.appendChild(none);
                }
            })
            .catch(function () { listBox.textContent = "Could not load comments."; });
    }

    function sendComment(post) {
        var input = post.querySelector(".fd-comment-input");
        var text = input.value.trim();

        if (!text) { return; }

        var btn = post.querySelector(".fd-send");
        btn.disabled = true;

        send("comment_add", { post_id: post.dataset.id, comment_text: text }, function (json) {
            btn.disabled = false;

            if (!json.ok) { toast(json.message || "Could not post the comment."); return; }

            var listBox = post.querySelector(".fd-comment-list");
            var none = listBox.querySelector(".fd-no-comments");
            if (none) { none.remove(); }

            if (listBox.textContent === "Loading…") { listBox.textContent = ""; }

            listBox.appendChild(buildComment(json.comment));
            post.querySelector(".fd-comments").dataset.loaded = "1";
            setCommentCount(post, json.count);
            input.value = "";
        });
    }

    function toggleLike(post, fromDoubleTap) {
        var btn = post.querySelector(".fd-like");

        // double tap on the photo only ever likes (never un-likes)
        if (fromDoubleTap && btn.classList.contains("on")) { popHeart(post); return; }

        // Show the change at once, fix it if the server says no
        var wasOn = btn.classList.contains("on");
        var countEl = post.querySelector(".fd-like-count");
        var before = parseInt(countEl.textContent, 10) || 0;
        var guess = Math.max(0, before + (wasOn ? -1 : 1));

        function paint(on, n) {
            btn.classList.toggle("on", on);
            btn.setAttribute("aria-pressed", on ? "true" : "false");
            countEl.textContent = n;
            post.querySelector(".fd-like-word").textContent = plural(n, "like", "likes");
        }

        paint(!wasOn, guess);
        if (!wasOn) { btn.classList.add("pop"); setTimeout(function () { btn.classList.remove("pop"); }, 450); }
        if (fromDoubleTap || !wasOn) { if (post.querySelector(".fd-heart")) { popHeart(post); } }

        send("like", { post_id: post.dataset.id }, function (json) {
            if (!json.ok) { paint(wasOn, before); toast(json.message || "Could not like."); return; }
            paint(json.liked, json.count);
        });
    }

    function popHeart(post) {
        var heart = post.querySelector(".fd-heart");
        if (!heart) { return; }
        heart.classList.remove("show");
        void heart.offsetWidth;
        heart.classList.add("show");
    }

    function toggleSave(post) {
        var btn = post.querySelector(".fd-save");

        send("save", { post_id: post.dataset.id }, function (json) {
            if (!json.ok) { toast(json.message || "Could not save."); return; }

            btn.classList.toggle("on", json.saved);
            btn.setAttribute("aria-pressed", json.saved ? "true" : "false");
            btn.querySelector("span").textContent = json.saved ? "Saved" : "Save";
            toast(json.saved ? "Saved to your list" : "Removed from saved");

            // On the "Saved" tab an un-saved post leaves the list
            var tab = document.getElementById("fd-sentinel");
            if (!json.saved && tab && tab.dataset.filter === "saved") {
                post.classList.add("fd-gone");
                setTimeout(function () { post.remove(); updateEmpty(); }, 300);
            }
        });
    }

    // "Helpful" on a regret story card
    function toggleHelpful(post) {
        var btn = post.querySelector(".fd-helpful");
        var countEl = post.querySelector(".fd-help-count");
        var wordEl = post.querySelector(".fd-help-word");
        var wasOn = btn.classList.contains("on");
        var before = parseInt(countEl.textContent, 10) || 0;

        function paint(on, n) {
            btn.classList.toggle("on", on);
            btn.setAttribute("aria-pressed", on ? "true" : "false");
            countEl.textContent = n;
            wordEl.textContent = n === 1 ? "person found this helpful" : "people found this helpful";
        }

        paint(!wasOn, Math.max(0, before + (wasOn ? -1 : 1)));
        btn.classList.add("pop");
        setTimeout(function () { btn.classList.remove("pop"); }, 450);

        send("helpful", { regret_id: post.dataset.regret }, function (json) {
            if (!json.ok) { paint(wasOn, before); toast(json.message || "Could not update."); return; }
            paint(json.helped, json.count);
        });
    }

    function sharePost(post, button) {
        var link = (button && button.dataset.url) || ("feed.php?post=" + post.dataset.id);
        var url = new URL(link, window.location.href).href;

        if (navigator.share) {
            navigator.share({ title: "Regret Exchange", url: url }).catch(function () {});
            return;
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(
                function () { toast("Link copied!"); },
                function () { window.prompt("Copy this link:", url); }
            );
        } else {
            window.prompt("Copy this link:", url);
        }
    }

    function deletePost(post) {
        if (!window.confirm("Delete this post? This cannot be undone.")) { return; }

        send("delete", { post_id: post.dataset.id }, function (json) {
            if (!json.ok) { toast(json.message || "Could not delete."); return; }

            post.classList.add("fd-gone");
            setTimeout(function () { post.remove(); updateEmpty(); }, 300);
            toast("Post deleted");
        });
    }

    list.addEventListener("click", function (e) {
        var post = e.target.closest(".fd-post");
        if (!post) { return; }

        if (e.target.closest(".fd-like")) { toggleLike(post, false); }
        else if (e.target.closest(".fd-comment-toggle")) { openComments(post); }
        else if (e.target.closest(".fd-save")) { toggleSave(post); }
        else if (e.target.closest(".fd-share")) { sharePost(post, e.target.closest(".fd-share")); }
        else if (e.target.closest(".fd-helpful")) { toggleHelpful(post); }
        else if (e.target.closest(".fd-delete")) { deletePost(post); }
        else if (e.target.closest(".fd-send")) { sendComment(post); }
        else if (e.target.closest(".fd-comment-del")) {
            var row = e.target.closest(".fd-comment");

            send("comment_delete", { comment_id: row.dataset.id }, function (json) {
                if (!json.ok) { toast(json.message || "Could not delete."); return; }
                row.remove();
                setCommentCount(post, json.count);
            });
        }
    });

    list.addEventListener("keydown", function (e) {
        if (e.key === "Enter" && e.target.classList.contains("fd-comment-input")) {
            e.preventDefault();
            sendComment(e.target.closest(".fd-post"));
        }
    });

    // double tap / double click on a photo = like
    list.addEventListener("dblclick", function (e) {
        var media = e.target.closest(".fd-media");
        if (media) { toggleLike(media.closest(".fd-post"), true); }
    });

    // ================= Endless scrolling =================
    var sentinel = document.getElementById("fd-sentinel");
    var moreBtn = document.getElementById("fd-more");
    var loading = false;

    function loadMore() {
        var next = parseInt(sentinel.dataset.next, 10) || 0;

        if (loading || !next) { return; }

        loading = true;
        sentinel.classList.add("loading");

        fetch(API + "?action=load&filter=" + encodeURIComponent(sentinel.dataset.filter) + "&offset=" + next, {
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (!json.ok) { toast(json.message || "Could not load more."); return; }

                var holder = document.createElement("div");
                holder.innerHTML = json.html;

                while (holder.firstElementChild) {
                    var card = holder.firstElementChild;

                    // a card may already be on the page (new cards shift the pages)
                    var key = (window.CSS && CSS.escape) ? CSS.escape(card.dataset.key || "") : (card.dataset.key || "").replace(/"/g, "");
                    if (list.querySelector('[data-key="' + key + '"]')) { card.remove(); }
                    else { list.appendChild(card); }
                }

                sentinel.dataset.next = json.next;
                sentinel.hidden = !json.next;
            })
            .catch(function () { toast("Network problem. Please try again."); })
            .then(function () {
                loading = false;
                sentinel.classList.remove("loading");
            });
    }

    if (sentinel) {
        moreBtn.addEventListener("click", loadMore);

        if ("IntersectionObserver" in window) {
            new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting) { loadMore(); }
            }, { rootMargin: "400px" }).observe(sentinel);
        }
    }

    // Coming from a notification (feed.php?post=12#comment-5):
    // open the comments and show the exact comment
    (function openFromLink() {
        var m = window.location.hash.match(/^#(comments|comment-(\d+))$/);
        var post = list.querySelector(".fd-post[data-id]");

        if (!m || !post) { return; }

        openComments(post);
        post.scrollIntoView({ block: "start" });

        if (!m[2]) { return; }

        var tries = 0;
        var timer = setInterval(function () {
            var row = post.querySelector('.fd-comment[data-id="' + m[2] + '"]');
            tries++;

            if (row) {
                clearInterval(timer);
                row.scrollIntoView({ block: "center", behavior: "smooth" });
                row.classList.add("fd-flash");
            } else if (tries > 40) {
                clearInterval(timer);
            }
        }, 150);
    })();
})();