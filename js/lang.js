/*
 * English / Bangla switch.
 *
 * How it works: the pages stay in English. When Bangla is chosen, this file
 * finds every English sentence on the page and swaps it for the Bangla one
 * from the list (DICT) below. Choosing English puts the original back.
 * The choice is remembered in the browser.
 *
 * To translate a new sentence, add one line to DICT:
 *     "English text exactly as on the page": "বাংলা লেখা",
 * Stories, comments and names written by members are never changed.
 */
(function () {
    "use strict";

    var KEY = "regret-lang";
    var root = document.documentElement;

    // ------------------------------------------------------------------
    // 1) The list of sentences
    // ------------------------------------------------------------------
    var DICT = {
        // ----- Menu, footer, common -----
        "Home": "হোম",
        "Categories": "ক্যাটাগরি",
        "Explore": "এক্সপ্লোর",
        "About": "আমাদের সম্পর্কে",
        "Feed": "ফিড",
        "Dashboard": "ড্যাশবোর্ড",
        "Notifications": "নোটিফিকেশন",
        "Admin Panel": "অ্যাডমিন প্যানেল",
        "Logout": "লগআউট",
        "Login": "লগইন",
        "Register": "রেজিস্টার",
        "Open menu": "মেনু খুলুন",
        "Overview": "সারসংক্ষেপ",
        "Users": "ব্যবহারকারী",
        "Stories": "গল্প",
        "Comments": "মন্তব্য",
        "Reports": "রিপোর্ট",
        "Announcements": "ঘোষণা",
        "Light mode": "লাইট মোড",
        "Dark mode": "ডার্ক মোড",
        "System (auto)": "সিস্টেম (অটো)",
        "Colour theme": "রঙের থিম",
        "Learn from mistakes. Grow from experiences.": "ভুল থেকে শিখুন। অভিজ্ঞতা থেকে এগিয়ে যান।",
        "Cancel": "বাতিল",
        "Edit": "এডিট",
        "Delete": "ডিলিট",
        "View": "দেখুন",
        "View all": "সব দেখুন",
        "or": "অথবা",

        // ----- Page titles (the part before "| Regret Exchange") -----
        "Learn and Grow": "শিখুন ও এগিয়ে চলুন",
        "Report Story": "গল্প রিপোর্ট",
        "Edit Regret": "আফসোস এডিট",
        "Forgot Password": "পাসওয়ার্ড ভুলে গেছেন",
        "Reset Password": "পাসওয়ার্ড রিসেট",

        // ----- Home page -----
        "YOUR EXPERIENCE CAN HELP SOMEONE": "আপনার অভিজ্ঞতা কাউকে সাহায্য করতে পারে",
        "Learn From Mistakes.": "ভুল থেকে শিখুন।",
        "Grow From Experiences.": "অভিজ্ঞতা থেকে এগিয়ে যান।",
        "Share your regrets, discover valuable lessons, and help others avoid the same mistakes.": "আপনার আফসোস শেয়ার করুন, মূল্যবান শিক্ষা খুঁজে নিন, আর অন্যদের একই ভুল এড়াতে সাহায্য করুন।",
        "Share Your Regret": "আপনার আফসোস শেয়ার করুন",
        "Explore Stories": "গল্প দেখুন",
        "Stories shared": "শেয়ার করা গল্প",
        "Community members": "কমিউনিটির সদস্য",
        "Times people felt helped": "যতবার মানুষ উপকৃত বোধ করেছেন",
        "SIMPLE AND SAFE": "সহজ ও নিরাপদ",
        "How It Works": "কীভাবে কাজ করে",
        "Three easy steps to turn a regret into a lesson.": "আফসোসকে শিক্ষায় বদলানোর তিনটি সহজ ধাপ।",
        "Share": "শেয়ার",
        "Write what happened, what you regret and what you learned.": "কী ঘটেছিল, কী নিয়ে আফসোস আর কী শিখেছেন তা লিখুন।",
        "Learn": "শিখুন",
        "Read real stories from others and avoid the same mistakes.": "অন্যদের আসল গল্প পড়ুন এবং একই ভুল এড়িয়ে চলুন।",
        "Support": "সমর্থন",
        "Comment and show support to stories that helped you.": "যে গল্প আপনাকে সাহায্য করেছে সেখানে মন্তব্য করুন ও সমর্থন জানান।",
        "DISCOVER": "আবিষ্কার করুন",
        "Explore Categories": "ক্যাটাগরি দেখুন",
        "Find experiences related to your interests.": "আপনার আগ্রহের সাথে মেলে এমন অভিজ্ঞতা খুঁজুন।",
        "Explore stories →": "গল্প দেখুন →",
        "No categories available.": "কোনো ক্যাটাগরি নেই।",
        "COMMUNITY STORIES": "কমিউনিটির গল্প",
        "Recent Regrets": "সাম্প্রতিক আফসোস",
        "Lessons shared by people in our community.": "আমাদের কমিউনিটির মানুষের শেয়ার করা শিক্ষা।",
        "Read Story →": "গল্প পড়ুন →",
        "Our story collection is just beginning.": "আমাদের গল্পের সংগ্রহ সবে শুরু হয়েছে।",
        "Be among the first to share a lesson from your experience.": "আপনার অভিজ্ঞতার শিক্ষা শেয়ার করা প্রথম কয়েকজনের একজন হোন।",
        "WHY REGRET EXCHANGE?": "কেন REGRET EXCHANGE?",
        "Turn Regret Into": "আফসোসকে বদলে নিন",
        "Wisdom": "প্রজ্ঞায়",
        "Everyone carries a few “I wish I had known” moments. Here, those moments become lessons. Share what life taught you the hard way, and help someone else make a better choice.": "প্রত্যেকের জীবনেই কিছু “ইশ, যদি আগে জানতাম” মুহূর্ত থাকে। এখানে সেই মুহূর্তগুলোই শিক্ষা হয়ে ওঠে। জীবন আপনাকে কঠিন পথে যা শিখিয়েছে তা শেয়ার করুন এবং অন্য কাউকে ভালো সিদ্ধান্ত নিতে সাহায্য করুন।",
        "Share your story": "আপনার গল্প শেয়ার করুন",
        "Write what happened and what you learned, in your own words.": "কী ঘটেছিল আর কী শিখেছেন, নিজের ভাষায় লিখুন।",
        "Learn from others": "অন্যদের থেকে শিখুন",
        "Read real experiences before you face the same decision.": "একই সিদ্ধান্তের মুখে পড়ার আগে আসল অভিজ্ঞতাগুলো পড়ুন।",
        "Grow together": "একসাথে এগিয়ে চলুন",
        "Support each other and turn every mistake into progress.": "একে অপরকে সমর্থন করুন এবং প্রতিটি ভুলকে অগ্রগতিতে বদলে দিন।",
        "Grow": "এগিয়ে চলুন",
        "THE PEOPLE BEHIND IT": "এর পেছনের মানুষেরা",
        "Meet the Team": "আমাদের টিম",
        "The people who created Regret Exchange.": "যারা Regret Exchange তৈরি করেছেন।",
        "GUIDANCE AND SUPPORT": "দিকনির্দেশনা ও সহায়তা",
        "Our Advisor": "আমাদের উপদেষ্টা",
        "Thank you for the advice and guidance that helped us improve.": "আমাদের উন্নতিতে সাহায্য করা পরামর্শ ও দিকনির্দেশনার জন্য ধন্যবাদ।",
        "✨ YOUR TURN": "✨ এবার আপনার পালা",
        "Got a lesson": "আপনার কাছে একটি শিক্ষা আছে",
        "to share?": "শেয়ার করার মতো?",
        "Your story could save someone from the same mistake.": "আপনার গল্প কাউকে একই ভুল থেকে বাঁচাতে পারে।",
        "One honest story can change someone’s next decision.": "একটি সৎ গল্প কারও পরের সিদ্ধান্ত বদলে দিতে পারে।",
        "People sharing their experiences": "নিজেদের অভিজ্ঞতা শেয়ার করছেন কয়েকজন মানুষ",
        "A small plant growing on a hill at sunrise": "সূর্যোদয়ের সময় পাহাড়ে একটি ছোট চারাগাছ বেড়ে উঠছে",

        // ----- Categories and Explore -----
        "Browse by topic": "বিষয় অনুযায়ী খুঁজুন",
        "Browse →": "দেখুন →",
        "No categories found.": "কোনো ক্যাটাগরি পাওয়া যায়নি।",
        "Explore Regrets": "আফসোস এক্সপ্লোর করুন",
        "Real experiences": "আসল অভিজ্ঞতা",
        "Discover real experiences, learn valuable lessons, and make better decisions.": "আসল অভিজ্ঞতা জানুন, মূল্যবান শিক্ষা নিন এবং আরও ভালো সিদ্ধান্ত নিন।",
        "Search": "খুঁজুন",
        "Search stories": "গল্প খুঁজুন",
        "Search by title, lesson or advice...": "শিরোনাম, শিক্ষা বা পরামর্শ দিয়ে খুঁজুন...",
        "Helpful votes": "সহায়ক ভোট",
        "All": "সব",
        "Clear filters": "ফিল্টার মুছুন",
        "Read story": "গল্প পড়ুন",
        "No stories found": "কোনো গল্প পাওয়া যায়নি",
        "No stories match your search. Try different words, another category, or check back later.": "আপনার সার্চের সাথে কোনো গল্প মেলেনি। অন্য শব্দ বা অন্য ক্যাটাগরি চেষ্টা করুন, অথবা পরে আবার দেখুন।",
        "View all stories": "সব গল্প দেখুন",

        // ----- Story page -----
        "Admin view:": "অ্যাডমিন ভিউ:",
        "this story is hidden. Other users cannot see it.": "এই গল্পটি লুকানো আছে। অন্য ব্যবহারকারীরা এটি দেখতে পাবেন না।",
        "Back to Explore Stories": "গল্প এক্সপ্লোরে ফিরুন",
        "Copy link": "লিংক কপি করুন",
        "Report this story": "এই গল্প রিপোর্ট করুন",
        "Post Comment": "মন্তব্য করুন",
        "create an account": "অ্যাকাউন্ট খুলুন",
        "to write a comment.": "মন্তব্য লিখতে।",
        "Author": "লেখক",
        "No comments yet. Be the first to comment!": "এখনো কোনো মন্তব্য নেই। প্রথম মন্তব্যটি আপনিই করুন!",
        "Helpful here": "এখানে সহায়ক",
        "Member since": "সদস্য হয়েছেন",
        "No other stories in this category yet.": "এই ক্যাটাগরিতে আর কোনো গল্প নেই।",
        "Admin actions": "অ্যাডমিনের কাজ",
        "You are signed in as an administrator.": "আপনি অ্যাডমিন হিসেবে সাইন ইন করেছেন।",
        "Hide this story": "এই গল্প লুকান",
        "Delete this story": "এই গল্প ডিলিট করুন",
        "Share your thoughts or encouragement...": "আপনার ভাবনা বা উৎসাহের কথা লিখুন...",
        "hidden": "লুকানো",

        // ----- Share a regret / edit a regret / my regrets -----
        "Back to Dashboard": "ড্যাশবোর্ডে ফিরুন",
        "Your story matters": "আপনার গল্পের মূল্য আছে",
        "Tell what happened and what you learned. Your experience can help someone make a better choice.": "কী ঘটেছিল আর আপনি কী শিখেছেন তা বলুন। আপনার অভিজ্ঞতা কাউকে ভালো সিদ্ধান্ত নিতে সাহায্য করতে পারে।",
        "See my regrets": "আমার আফসোসগুলো দেখুন",
        "The basics": "মূল তথ্য",
        "Choose a topic and give your story a title.": "একটি বিষয় বেছে নিন এবং গল্পের একটি শিরোনাম দিন।",
        "Category": "ক্যাটাগরি",
        "Select a category": "ক্যাটাগরি বেছে নিন",
        "Regret Title": "আফসোসের শিরোনাম",
        "Your story": "আপনার গল্প",
        "Describe the situation and how you feel about it.": "পরিস্থিতিটা এবং এ নিয়ে আপনার অনুভূতি বর্ণনা করুন।",
        "What Happened?": "কী ঘটেছিল?",
        "My Regret": "আমার আফসোস",
        "The lesson": "শিক্ষা",
        "This is the part that helps others the most.": "এই অংশটাই অন্যদের সবচেয়ে বেশি সাহায্য করে।",
        "What I Learned": "আমি যা শিখেছি",
        "Advice for Others": "অন্যদের জন্য পরামর্শ",
        "Publish Regret": "আফসোস প্রকাশ করুন",
        "Tips for a helpful story": "একটি সহায়ক গল্পের জন্য কিছু পরামর্শ",
        "Be honest": "সৎ থাকুন",
        "Real feelings help readers connect with you.": "আসল অনুভূতি পাঠকদের আপনার সাথে যুক্ত হতে সাহায্য করে।",
        "Be specific": "স্পষ্ট করে বলুন",
        "Say what happened and what you chose to do.": "কী ঘটেছিল আর আপনি কী করার সিদ্ধান্ত নিয়েছিলেন তা বলুন।",
        "Focus on the lesson": "শিক্ষার ওপর মনোযোগ দিন",
        "What would you do differently today?": "আজ হলে আপনি কী আলাদা করতেন?",
        "Protect privacy": "গোপনীয়তা রক্ষা করুন",
        "Do not write real names or private details of others.": "অন্যদের আসল নাম বা ব্যক্তিগত তথ্য লিখবেন না।",
        "Give your story a short, clear title": "গল্পের একটি ছোট ও পরিষ্কার শিরোনাম দিন",
        "Describe your experience...": "আপনার অভিজ্ঞতা বর্ণনা করুন...",
        "What do you regret about this experience?": "এই অভিজ্ঞতা নিয়ে আপনার কী নিয়ে আফসোস?",
        "What lesson did you learn?": "আপনি কী শিক্ষা পেয়েছেন?",
        "What advice would you give to others?": "অন্যদের আপনি কী পরামর্শ দেবেন?",
        "Back to My Regrets": "আমার আফসোসে ফিরুন",
        "Edit Your Regret": "আপনার আফসোস এডিট করুন",
        "My Regrets": "আমার আফসোস",
        "This story is hidden from other users by an admin.": "অ্যাডমিন এই গল্পটি অন্য ব্যবহারকারীদের থেকে লুকিয়ে রেখেছেন।",

        // ----- Dashboard and profile -----
        "Learn from your experiences and help others learn from yours.": "নিজের অভিজ্ঞতা থেকে শিখুন এবং অন্যদেরও আপনার অভিজ্ঞতা থেকে শিখতে সাহায্য করুন।",
        "Open Admin Panel": "অ্যাডমিন প্যানেল খুলুন",
        "+ Share Your Regret": "+ আপনার আফসোস শেয়ার করুন",
        "Edit Profile": "প্রোফাইল এডিট",
        "Quick Actions": "দ্রুত কাজ",
        "Admin Tools": "অ্যাডমিন টুলস",
        "My Recent Regrets": "আমার সাম্প্রতিক আফসোস",
        "You haven't shared any regrets yet.": "আপনি এখনো কোনো আফসোস শেয়ার করেননি।",
        "Start by sharing an experience and the lesson you learned.": "একটি অভিজ্ঞতা আর তা থেকে পাওয়া শিক্ষা শেয়ার করে শুরু করুন।",
        "Share Your First Regret": "আপনার প্রথম আফসোস শেয়ার করুন",
        "Your profile picture": "আপনার প্রোফাইল ছবি",
        "My Profile": "আমার প্রোফাইল",
        "View and update your account information.": "আপনার অ্যাকাউন্টের তথ্য দেখুন ও আপডেট করুন।",
        "Email:": "ইমেইল:",
        "Account Type:": "অ্যাকাউন্টের ধরন:",
        "Member Since:": "সদস্য হয়েছেন:",
        "Update Profile": "প্রোফাইল আপডেট করুন",
        "View My Profile": "আমার প্রোফাইল দেখুন",
        "Update your photo, name and bio so people know who you are.": "আপনার ছবি, নাম ও বায়ো আপডেট করুন, যাতে সবাই আপনাকে চিনতে পারে।",
        "Remove photo": "ছবি সরান",
        "Undo remove": "সরানো বাতিল করুন",
        "JPG, PNG or WEBP, up to 2 MB.": "JPG, PNG বা WEBP, সর্বোচ্চ ২ MB।",
        "Your details": "আপনার তথ্য",
        "This is what other members see next to your stories.": "আপনার গল্পের পাশে অন্য সদস্যরা এটাই দেখে।",
        "Full Name": "পুরো নাম",
        "About Me (Bio)": "আমার সম্পর্কে (বায়ো)",
        "Account": "অ্যাকাউন্ট",
        "Email": "ইমেইল",
        "Account type": "অ্যাকাউন্টের ধরন",
        "Save Changes": "পরিবর্তন সেভ করুন",
        "Write a little about yourself...": "নিজের সম্পর্কে একটু লিখুন...",
        "Delete account": "অ্যাকাউন্ট ডিলিট",
        "Permanently remove your account and everything you shared. This cannot be undone.": "আপনার অ্যাকাউন্ট ও শেয়ার করা সবকিছু স্থায়ীভাবে মুছে ফেলুন। এটি আর ফেরানো যাবে না।",
        "Delete my account": "আমার অ্যাকাউন্ট ডিলিট করুন",

        // ----- Delete account page -----
        "Delete Account": "অ্যাকাউন্ট ডিলিট",
        "Delete your account": "আপনার অ্যাকাউন্ট ডিলিট করুন",
        "Your account has been deleted": "আপনার অ্যাকাউন্ট মুছে ফেলা হয়েছে",
        "Your account and everything you shared were removed. We sent a confirmation to your email. Thank you for being part of Regret Exchange.": "আপনার অ্যাকাউন্ট এবং আপনার শেয়ার করা সবকিছু মুছে ফেলা হয়েছে। আপনার ইমেইলে একটি নিশ্চিতকরণ বার্তা পাঠানো হয়েছে। Regret Exchange-এর অংশ হওয়ার জন্য ধন্যবাদ।",
        "Go to Home": "হোমে যান",
        "Admin accounts cannot be deleted from here. Please ask another admin to change your role first.": "অ্যাডমিন অ্যাকাউন্ট এখান থেকে ডিলিট করা যায় না। আগে অন্য একজন অ্যাডমিনকে বলুন আপনার ভূমিকা বদলে দিতে।",
        "Back to Edit Profile": "প্রোফাইল এডিটে ফিরুন",
        "You are about to delete the account of": "আপনি এই অ্যাকাউন্টটি মুছে ফেলতে যাচ্ছেন:",
        ". This": "। এটি",
        "cannot be undone": "আর ফেরানো যাবে না",
        ". These will be deleted for ever:": "। নিচের সবকিছু চিরতরে মুছে যাবে:",
        "Your profile, photo and bio": "আপনার প্রোফাইল, ছবি ও বায়ো",
        "All your stories, with their comments and votes": "আপনার সব গল্প, সেগুলোর মন্তব্য ও ভোটসহ",
        "Your comments, votes and reports on other stories": "অন্যদের গল্পে আপনার মন্তব্য, ভোট ও রিপোর্ট",
        "Your feed posts, photos, likes and saves": "আপনার ফিড পোস্ট, ছবি, লাইক ও সেভ",
        "Your notifications": "আপনার নোটিফিকেশন",
        "I understand that my account and all my data will be deleted for ever.": "আমি বুঝতে পারছি যে আমার অ্যাকাউন্ট এবং সব তথ্য চিরতরে মুছে যাবে।",

        // ----- Notifications -----
        "Stay updated": "আপডেট থাকুন",
        "My Notifications": "আমার নোটিফিকেশন",
        "You have": "আপনার",
        "You are all caught up. New activity on your stories will show here.": "আপনি সব দেখে ফেলেছেন। আপনার গল্পে নতুন কিছু হলে এখানে দেখা যাবে।",
        "Mark all as read": "সবগুলো পঠিত করুন",
        "Unread": "অপঠিত",
        "Mark as read": "পঠিত করুন",
        "No unread notifications": "কোনো অপঠিত নোটিফিকেশন নেই",
        "You have read everything. Nice work!": "আপনি সবকিছু পড়ে ফেলেছেন। চমৎকার!",
        "See all notifications": "সব নোটিফিকেশন দেখুন",
        "No notifications yet": "এখনো কোনো নোটিফিকেশন নেই",
        "When someone finds your story helpful or comments on it,": "কেউ আপনার গল্পকে সহায়ক মনে করলে বা মন্তব্য করলে,",
        "you will see it here.": "তা এখানে দেখতে পাবেন।",

        // ----- Report a story -----
        "Back to Story": "গল্পে ফিরুন",
        "Report This Story": "এই গল্প রিপোর্ট করুন",
        "Tell us why this story should be reviewed by an administrator.": "কেন এই গল্পটি অ্যাডমিনের পর্যালোচনা করা উচিত তা আমাদের জানান।",
        "Reason for reporting:": "রিপোর্টের কারণ:",
        "Submit Report": "রিপোর্ট জমা দিন",
        "Explain the reason...": "কারণটা ব্যাখ্যা করুন...",

        // ----- Feed -----
        "Your short thought will look like this": "আপনার ছোট ভাবনা দেখতে এমন হবে",
        "Feeling": "অনুভূতি",
        "Colour": "রং",
        "Place": "অবস্থান",
        "Top": "উপরে",
        "Middle": "মাঝে",
        "Bottom": "নিচে",
        "Style": "স্টাইল",
        "Photo": "ছবি",
        "Post": "পোস্ট",
        "← Back to feed": "← ফিডে ফিরুন",
        "Load more": "আরও দেখুন",
        "Preview": "প্রিভিউ",
        "Write on the photo (optional)": "ছবির ওপর লিখুন (ঐচ্ছিক)",
        "Feed tabs": "ফিড ট্যাব",
        "comment": "মন্তব্য",
        "comments": "মন্তব্য",
        "person found this helpful": "জন সহায়ক মনে করেছেন",
        "people found this helpful": "জন সহায়ক মনে করেছেন",
        "Share a short thought…": "একটি ছোট ভাবনা শেয়ার করুন…",
        "Copy this link:": "এই লিংকটি কপি করুন:",
        "Saved to your list": "আপনার তালিকায় সেভ হয়েছে",
        "Removed from saved": "সেভ করা থেকে সরানো হয়েছে",
        "Post deleted": "পোস্ট ডিলিট হয়েছে",

        // ----- Login, register, password pages -----
        "Welcome Back!": "আবার স্বাগতম!",
        "Login to your Regret Exchange account.": "আপনার Regret Exchange অ্যাকাউন্টে লগইন করুন।",
        "Email Address": "ইমেইল ঠিকানা",
        "Password": "পাসওয়ার্ড",
        "Show password": "পাসওয়ার্ড দেখান",
        "Forgot password?": "পাসওয়ার্ড ভুলে গেছেন?",
        "Don't have an account?": "অ্যাকাউন্ট নেই?",
        "Create an account": "অ্যাকাউন্ট খুলুন",
        "Create Account": "অ্যাকাউন্ট খুলুন",
        "Join Regret Exchange and learn from experiences.": "Regret Exchange-এ যোগ দিন এবং অভিজ্ঞতা থেকে শিখুন।",
        "Confirm Password": "পাসওয়ার্ড নিশ্চিত করুন",
        "Profile Picture (optional)": "প্রোফাইল ছবি (ঐচ্ছিক)",
        "Already have an account?": "আগে থেকেই অ্যাকাউন্ট আছে?",
        "Forgot Password?": "পাসওয়ার্ড ভুলে গেছেন?",
        "Enter your email and we will send you a 6-digit verification code.": "আপনার ইমেইল দিন, আমরা একটি ৬ সংখ্যার ভেরিফিকেশন কোড পাঠাব।",
        "Send Code": "কোড পাঠান",
        "Back to Login": "লগইনে ফিরুন",
        "Enter Verification Code": "ভেরিফিকেশন কোড দিন",
        "If an account exists for": "যদি এই ঠিকানায় অ্যাকাউন্ট থাকে:",
        ", we sent it a 6-digit code. It works for 10 minutes.": ", তাহলে সেখানে একটি ৬ সংখ্যার কোড পাঠানো হয়েছে। কোডটি ১০ মিনিট পর্যন্ত কাজ করবে।",
        "Local testing only:": "শুধু লোকাল টেস্টের জন্য:",
        "email is not set up, so your code is": "ইমেইল সেট করা নেই, তাই আপনার কোড",
        "6-digit code": "৬ সংখ্যার কোড",
        "Verify Code": "কোড ভেরিফাই করুন",
        "Did not get a code?": "কোড পাননি?",
        "Send a new code": "নতুন কোড পাঠান",
        "Wrong email?": "ইমেইল ভুল?",
        "Use a different email": "অন্য ইমেইল ব্যবহার করুন",
        "Verification Needed": "ভেরিফিকেশন দরকার",
        "Please verify your email code first.": "আগে আপনার ইমেইলের কোড ভেরিফাই করুন।",
        "Start again": "আবার শুরু করুন",
        "Choose a New Password": "নতুন পাসওয়ার্ড বেছে নিন",
        "Your code is verified. Enter a new password.": "আপনার কোড ভেরিফাই হয়েছে। একটি নতুন পাসওয়ার্ড দিন।",
        "New Password": "নতুন পাসওয়ার্ড",
        "Confirm New Password": "নতুন পাসওয়ার্ড নিশ্চিত করুন",
        "Update Password": "পাসওয়ার্ড আপডেট করুন",
        "Google sign-in could not load. Check your internet and refresh the page.": "Google সাইন-ইন লোড হয়নি। ইন্টারনেট দেখে পেজ রিফ্রেশ করুন।",

        // ----- Side panel of the login pages -----
        "Welcome back": "আবার স্বাগতম",
        "Log in to read real stories, share your own and help others learn.": "আসল গল্প পড়তে, নিজের গল্প শেয়ার করতে আর অন্যদের শিখতে সাহায্য করতে লগইন করুন।",
        "Read real experiences": "আসল অভিজ্ঞতা পড়ুন",
        "Share what you learned": "যা শিখেছেন তা শেয়ার করুন",
        "Support others with a Helpful vote": "‘সহায়ক’ ভোট দিয়ে অন্যদের সমর্থন করুন",
        "Join the community": "কমিউনিটিতে যোগ দিন",
        "Create a free account and turn your regrets into lessons for others.": "বিনামূল্যে অ্যাকাউন্ট খুলুন এবং আপনার আফসোসকে অন্যদের জন্য শিক্ষায় বদলে দিন।",
        "It takes less than a minute": "এক মিনিটেরও কম সময় লাগে",
        "Share your story safely": "নিরাপদে আপনার গল্প শেয়ার করুন",
        "Your photo is optional": "ছবি দেওয়া ঐচ্ছিক",
        "Forgot your password?": "পাসওয়ার্ড ভুলে গেছেন?",
        "No problem. We will send a 6-digit code to your email so you can choose a new one.": "চিন্তা নেই। আপনার ইমেইলে একটি ৬ সংখ্যার কোড পাঠাব, যাতে নতুন পাসওয়ার্ড বেছে নিতে পারেন।",
        "Enter your email": "ইমেইল দিন",
        "Type the code we send": "আমাদের পাঠানো কোডটি লিখুন",
        "Choose a new password": "নতুন পাসওয়ার্ড বেছে নিন",
        "Check your email": "আপনার ইমেইল দেখুন",
        "We sent a 6-digit code. It works for 10 minutes.": "আমরা একটি ৬ সংখ্যার কোড পাঠিয়েছি। কোডটি ১০ মিনিট কাজ করবে।",
        "Look in your inbox": "ইনবক্স দেখুন",
        "Check Spam if you cannot find it": "না পেলে স্প্যাম ফোল্ডার দেখুন",
        "You can ask for a new code": "আপনি নতুন কোড চাইতে পারেন",
        "Almost done": "প্রায় শেষ",
        "Your code is verified. Choose a strong new password for your account.": "আপনার কোড ভেরিফাই হয়েছে। অ্যাকাউন্টের জন্য একটি শক্ত নতুন পাসওয়ার্ড বেছে নিন।",
        "At least 8 characters": "কমপক্ষে ৮ অক্ষর",
        "Mix letters and numbers": "অক্ষর ও সংখ্যা মিশিয়ে দিন",
        "Do not share it with anyone": "কারও সাথে শেয়ার করবেন না",
        "Lesson learned": "শেখা শিক্ষা",
        "Time is the one thing you cannot buy back.": "সময়ই একমাত্র জিনিস যা টাকা দিয়ে ফেরত কেনা যায় না।",
        "My advice": "আমার পরামর্শ",
        "Start today, not tomorrow.": "আজই শুরু করুন, কাল নয়।",
        "Helpful": "সহায়ক",
        "124 people felt this story helped them.": "১২৪ জন মনে করেছেন এই গল্পটি তাদের সাহায্য করেছে।",
        "Every regret holds a lesson, if we share it.": "প্রতিটি আফসোসের মধ্যেই একটি শিক্ষা থাকে, যদি আমরা তা শেয়ার করি।",
        "Share one mistake, save someone from making it.": "একটি ভুল শেয়ার করুন, কাউকে সেই ভুল থেকে বাঁচান।",
        "Learning is not about being perfect. It is about growing.": "শেখা মানে নিখুঁত হওয়া নয়, শেখা মানে এগিয়ে চলা।",
        "Back to home": "হোমে ফিরুন",

        // ----- Messages from the server -----
        "Your session expired. Please try again.": "আপনার সেশনের মেয়াদ শেষ হয়েছে। আবার চেষ্টা করুন।",
        "Your session expired. Please refresh the page and try again.": "আপনার সেশনের মেয়াদ শেষ হয়েছে। পেজ রিফ্রেশ করে আবার চেষ্টা করুন।",
        "Please fill in all fields.": "সবগুলো ঘর পূরণ করুন।",
        "All fields are required.": "সবগুলো ঘর পূরণ করা আবশ্যক।",
        "Title can have 200 characters and each text box 3000.": "শিরোনামে সর্বোচ্চ ২০০ অক্ষর আর প্রতিটি লেখার ঘরে সর্বোচ্চ ৩০০০ অক্ষর দেওয়া যাবে।",
        "Title cannot exceed 200 characters.": "শিরোনাম ২০০ অক্ষরের বেশি হতে পারবে না।",
        "Each text box can have at most 3000 characters.": "প্রতিটি লেখার ঘরে সর্বোচ্চ ৩০০০ অক্ষর দেওয়া যাবে।",
        "Please select a valid category.": "একটি সঠিক ক্যাটাগরি বেছে নিন।",
        "The selected category does not exist.": "বেছে নেওয়া ক্যাটাগরিটি নেই।",
        "Your regret has been published successfully!": "আপনার আফসোস সফলভাবে প্রকাশ হয়েছে!",
        "Unable to publish your regret. Please try again.": "আপনার আফসোস প্রকাশ করা যায়নি। আবার চেষ্টা করুন।",
        "Unable to update your regret. Please try again.": "আপনার আফসোস আপডেট করা যায়নি। আবার চেষ্টা করুন।",
        "Admin accounts cannot be deleted here.": "অ্যাডমিন অ্যাকাউন্ট এখানে ডিলিট করা যায় না।",
        "Please type DELETE in capital letters to confirm.": "নিশ্চিত করতে বড় হাতের অক্ষরে DELETE লিখুন।",
        "Please tick the box to confirm that you understand.": "আপনি বুঝতে পেরেছেন তা নিশ্চিত করতে বক্সে টিক দিন।",
        "Could not delete your account. Please try again.": "আপনার অ্যাকাউন্ট ডিলিট করা যায়নি। আবার চেষ্টা করুন।",
        "Profile picture must be 2 MB or smaller.": "প্রোফাইল ছবি ২ MB বা তার চেয়ে ছোট হতে হবে।",
        "Profile picture upload failed. Please try again.": "প্রোফাইল ছবি আপলোড হয়নি। আবার চেষ্টা করুন।",
        "Invalid upload.": "আপলোডটি সঠিক নয়।",
        "Profile picture must be a JPG, PNG or WEBP image.": "প্রোফাইল ছবি JPG, PNG বা WEBP হতে হবে।",
        "Could not save the profile picture.": "প্রোফাইল ছবি সেভ করা যায়নি।",
        "Name is required.": "নাম দিতে হবে।",
        "Name cannot exceed 100 characters.": "নাম ১০০ অক্ষরের বেশি হতে পারবে না।",
        "Bio cannot exceed 1000 characters.": "বায়ো ১০০০ অক্ষরের বেশি হতে পারবে না।",
        "Your profile has been updated successfully.": "আপনার প্রোফাইল সফলভাবে আপডেট হয়েছে।",
        "Unable to update your profile. Please try again.": "প্রোফাইল আপডেট করা যায়নি। আবার চেষ্টা করুন।",
        "Please enter a valid email address.": "একটি সঠিক ইমেইল ঠিকানা দিন।",
        "Your account has been blocked. Please contact the admin.": "আপনার অ্যাকাউন্ট ব্লক করা হয়েছে। অ্যাডমিনের সাথে যোগাযোগ করুন।",
        "You were logged out because you were away for a while. Please log in again.": "অনেকক্ষণ নিষ্ক্রিয় ছিলেন বলে আপনাকে লগআউট করা হয়েছে। আবার লগইন করুন।",
        "Please enter your email and password.": "আপনার ইমেইল ও পাসওয়ার্ড দিন।",
        "Invalid email or password, or your account is unavailable.": "ইমেইল বা পাসওয়ার্ড ভুল, অথবা আপনার অ্যাকাউন্টটি পাওয়া যাচ্ছে না।",
        "Password must be at least 8 characters.": "পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।",
        "Passwords do not match.": "পাসওয়ার্ড দুটি মেলেনি।",
        "This email is already registered.": "এই ইমেইল আগেই রেজিস্টার করা আছে।",
        "Registration successful! Your account has been created.": "রেজিস্ট্রেশন সফল! আপনার অ্যাকাউন্ট তৈরি হয়েছে।",
        "Registration failed. Please try again.": "রেজিস্ট্রেশন ব্যর্থ হয়েছে। আবার চেষ্টা করুন।",
        "Comment cannot be empty.": "মন্তব্য ফাঁকা রাখা যাবে না।",
        "Comment cannot be longer than 2000 characters.": "মন্তব্য ২০০০ অক্ষরের বেশি হতে পারবে না।",
        "Unable to post your comment. Please try again.": "আপনার মন্তব্য পোস্ট করা যায়নি। আবার চেষ্টা করুন।",
        "Please enter a reason for reporting.": "রিপোর্টের কারণ লিখুন।",
        "You have already reported this story.": "আপনি এই গল্পটি আগেই রিপোর্ট করেছেন।",
        "Report submitted successfully.": "রিপোর্ট সফলভাবে জমা হয়েছে।",
        "Unable to submit report. Please try again.": "রিপোর্ট জমা দেওয়া যায়নি। আবার চেষ্টা করুন।",
        "Could not update your password. Please try again.": "আপনার পাসওয়ার্ড আপডেট করা যায়নি। আবার চেষ্টা করুন।",
        "Please enter the 6-digit code.": "৬ সংখ্যার কোডটি দিন।",
        "Invalid or expired code. Please check the code, or request a new one.": "কোডটি ভুল বা মেয়াদ শেষ। কোডটি আবার দেখুন, অথবা নতুন কোড চান।",
        "A new code has been sent. Please check your inbox and Spam folder. Only the newest code works. You can ask for another one after 1 minute.": "নতুন কোড পাঠানো হয়েছে। আপনার ইনবক্স ও স্প্যাম ফোল্ডার দেখুন। শুধু সবচেয়ে নতুন কোডটিই কাজ করবে। আরেকটি কোড চাইতে ১ মিনিট অপেক্ষা করুন।",
        "The image must be 5 MB or smaller.": "ছবি ৫ MB বা তার চেয়ে ছোট হতে হবে।",
        "Image upload failed. Please try again.": "ছবি আপলোড হয়নি। আবার চেষ্টা করুন।",
        "Please choose a JPG, PNG or WEBP image.": "JPG, PNG বা WEBP ছবি বেছে নিন।",
        "Could not save the image.": "ছবি সেভ করা যায়নি।",

        // ----- Messages made by the page scripts -----
        "This field is required.": "এই ঘরটি পূরণ করা আবশ্যক।",
        "Passwords match.": "পাসওয়ার্ড মিলেছে।",
        "Preview of the chosen photo": "বেছে নেওয়া ছবির প্রিভিউ",
        "Please wait...": "অপেক্ষা করুন...",
        "Link copied!": "লিংক কপি হয়েছে!",
        "Press Ctrl + C to copy the address bar.": "অ্যাড্রেস বার কপি করতে Ctrl + C চাপুন।",
        "Close message": "বার্তা বন্ধ করুন",
        "Remove my photo": "আমার ছবি সরান",
        "Your photo will be removed when you save.": "সেভ করলে আপনার ছবিটি সরে যাবে।",
        "Something went wrong.": "কিছু একটা সমস্যা হয়েছে।",
        "Unexpected answer from the server.": "সার্ভার থেকে অপ্রত্যাশিত উত্তর এসেছে।",
        "Network problem. Please try again.": "নেটওয়ার্কে সমস্যা। আবার চেষ্টা করুন।",
        "Write something first.": "আগে কিছু লিখুন।",
        "Could not post.": "পোস্ট করা যায়নি।",
        "Could not load comments.": "মন্তব্য লোড করা যায়নি।",
        "No comments yet. Be the first!": "এখনো কোনো মন্তব্য নেই। প্রথম হোন!",
        "Could not post the comment.": "মন্তব্য পোস্ট করা যায়নি।",
        "Could not like.": "লাইক দেওয়া যায়নি।",
        "Could not save.": "সেভ করা যায়নি।",
        "Could not update.": "আপডেট করা যায়নি।",
        "Could not delete.": "ডিলিট করা যায়নি।",
        "Could not load more.": "আরও লোড করা যায়নি।"
    };

    // Short words that are translated only inside one part of one page
    // (otherwise they could change other places by mistake).
    // Here: "Type DELETE to confirm" -> "নিশ্চিত করতে DELETE লিখুন"
    var SCOPED = [
        [".da-label", { "Type": "নিশ্চিত করতে", "to confirm": "লিখুন" }]
    ];

    // Sentences that contain a name, a number or a date. Each rule is
    // [pattern, function that makes the Bangla text].
    var BN_DIGITS = "০১২৩৪৫৬৭৮৯";
    var MONTHS = {
        Jan: "জানুয়ারি", Feb: "ফেব্রুয়ারি", Mar: "মার্চ", Apr: "এপ্রিল",
        May: "মে", Jun: "জুন", Jul: "জুলাই", Aug: "আগস্ট",
        Sep: "সেপ্টেম্বর", Oct: "অক্টোবর", Nov: "নভেম্বর", Dec: "ডিসেম্বর"
    };
    var STRENGTH = { Weak: "দুর্বল", Medium: "মাঝারি", Strong: "শক্তিশালী" };

    function bn(value) {
        return String(value).replace(/\d/g, function (d) { return BN_DIGITS.charAt(d); });
    }

    function month(m) {
        return MONTHS[m] || m;
    }

    var PATTERNS = [
        [/^Welcome back, (.+)!$/, function (m) { return "আবার স্বাগতম, " + m[1] + "!"; }],
        [/^What's on your mind,\s*(.*)\?$/, function (m) {
            return "আপনার মনে কী চলছে" + (m[1] ? ", " + m[1] : "") + "?";
        }],
        [/^Pick a topic and read stories from people who learned the hard way\. (\d+) categories, (\d+) published (?:story|stories)\.$/,
            function (m) {
                return "একটি বিষয় বেছে নিন এবং যারা কঠিন পথে শিখেছেন তাদের গল্প পড়ুন। "
                    + bn(m[1]) + "টি ক্যাটাগরি, " + bn(m[2]) + "টি প্রকাশিত গল্প।";
            }],
        [/^(?:story|stories) found(?: for "(.*)")?$/, function (m) {
            return "টি গল্প পাওয়া গেছে" + (m[1] ? " “" + m[1] + "” এর জন্য" : "");
        }],
        [/^unread (?:notification|notifications)\.$/, function () { return "টি অপঠিত নোটিফিকেশন আছে।"; }],
        [/^Created on (\d{1,2}) (\w{3}) (\d{4})$/, function (m) {
            return "তৈরির তারিখ: " + bn(m[1]) + " " + month(m[2]) + " " + bn(m[3]);
        }],
        [/^Member since (\w{3}) (\d{4})$/, function (m) {
            return "সদস্য হয়েছেন " + month(m[1]) + " " + bn(m[2]);
        }],
        [/^Since (\w{3}) (\d{4})$/, function (m) { return month(m[1]) + " " + bn(m[2]) + " থেকে"; }],
        [/^(\d+) min read$/, function (m) { return bn(m[1]) + " মিনিটে পড়া যায়"; }],
        [/^(\d+) helpful$/, function (m) { return bn(m[1]) + " জন সহায়ক মনে করেছেন"; }],
        [/^More in (.+)$/, function (m) { return m[1] + " ক্যাটাগরির আরও গল্প"; }],
        [/^Please use at least (\d+) characters\.$/, function (m) {
            return "কমপক্ষে " + bn(m[1]) + " অক্ষর ব্যবহার করুন।";
        }],
        [/^Too short \(use at least (\d+) characters\)$/, function (m) {
            return "খুব ছোট (কমপক্ষে " + bn(m[1]) + " অক্ষর দিন)";
        }],
        [/^Password strength: (Weak|Medium|Strong)$/, function (m) {
            return "পাসওয়ার্ডের শক্তি: " + STRENGTH[m[1]];
        }],
        [/^This photo is too big\. The limit is (\d+) MB\.$/, function (m) {
            return "এই ছবিটি অনেক বড়। সীমা " + bn(m[1]) + " MB।";
        }]
    ];

    // ------------------------------------------------------------------
    // 2) Helpers
    // ------------------------------------------------------------------
    // Same text with the quote marks and spaces made equal
    function norm(s) {
        return String(s)
            .replace(/[\u2018\u2019]/g, "'")
            .replace(/[\u201C\u201D]/g, '"')
            .replace(/\s+/g, " ")
            .trim();
    }

    var NDICT = {};
    Object.keys(DICT).forEach(function (k) { NDICT[norm(k)] = DICT[k]; });

    // Returns the Bangla text, or null when there is no translation
    function translate(str, near) {
        var core = norm(str);

        if (core === "") {
            return null;
        }

        var out = null;

        if (near) {
            for (var j = 0; j < SCOPED.length; j++) {
                if (near.closest(SCOPED[j][0]) && Object.prototype.hasOwnProperty.call(SCOPED[j][1], core)) {
                    out = SCOPED[j][1][core];
                }
            }
        }

        if (out === null && Object.prototype.hasOwnProperty.call(NDICT, core)) {
            out = NDICT[core];
        }

        if (out === null) {
            for (var i = 0; i < PATTERNS.length; i++) {
                var m = core.match(PATTERNS[i][0]);

                if (m) {
                    out = PATTERNS[i][1](m);
                    break;
                }
            }
        }

        // A number on its own (a count, a badge) gets Bangla digits
        if (out === null && /^\d+\+?$/.test(core)) {
            out = bn(core);
        }

        if (out === null) {
            return null;
        }

        // keep the spaces that were around the original text, except in
        // front of "টি ..." which must stick to the number before it
        var lead = /^টি/.test(out) ? "" : str.match(/^\s*/)[0];

        return lead + out + str.match(/\s*$/)[0];
    }

    var TEXT_SKIP = ".notranslate,[translate='no'],.logo,.auth-brand,.lang-switch,.google-placeholder,"
        + "script,style,textarea,code,pre,noscript";
    var ATTR_SKIP = ".notranslate,[translate='no'],.logo,.auth-brand,.lang-switch,.google-placeholder";
    var ATTRS = ["placeholder", "title", "aria-label", "alt", "value"];

    function skipped(node, selector) {
        var el = node.nodeType === 1 ? node : node.parentElement;

        return !el || !!el.closest(selector);
    }

    // ------------------------------------------------------------------
    // 3) Swapping the text
    // ------------------------------------------------------------------
    var lang = "en";
    var textMemo = new WeakMap();  // text node -> { original, shown }
    var attrMemo = new WeakMap();  // element   -> { attribute: { original, shown } }
    var titleOriginal = null;

    function fixText(node) {
        var memo = textMemo.get(node);

        if (lang === "bn") {
            if (skipped(node, TEXT_SKIP)) {
                return;
            }

            // If the page changed the text after we did, take the new text
            var source = (memo && node.nodeValue === memo.shown) ? memo.original : node.nodeValue;
            var out = translate(source, node.parentElement);

            if (out !== null) {
                textMemo.set(node, { original: source, shown: out });

                if (node.nodeValue !== out) {
                    node.nodeValue = out;
                }
            }
        } else if (memo) {
            if (node.nodeValue === memo.shown) {
                node.nodeValue = memo.original;
            }

            textMemo.delete(node);
        }
    }

    function fixAttributes(el) {
        if (skipped(el, ATTR_SKIP)) {
            return;
        }

        var memo = attrMemo.get(el) || {};

        ATTRS.forEach(function (name) {
            if (!el.hasAttribute(name)) {
                return;
            }

            // The value attribute is only text on buttons
            if (name === "value" && !(el.tagName === "INPUT" && /^(submit|button|reset)$/i.test(el.type))) {
                return;
            }

            var now = el.getAttribute(name);
            var item = memo[name];

            if (lang === "bn") {
                var source = (item && now === item.shown) ? item.original : now;
                var out = translate(source);

                if (out !== null) {
                    memo[name] = { original: source, shown: out };

                    if (now !== out) {
                        el.setAttribute(name, out);
                    }
                }
            } else if (item) {
                if (now === item.shown) {
                    el.setAttribute(name, item.original);
                }

                delete memo[name];
            }
        });

        attrMemo.set(el, memo);
    }

    function fixTitle() {
        if (titleOriginal === null) {
            titleOriginal = document.title;
        }

        if (lang !== "bn") {
            if (document.title !== titleOriginal) {
                document.title = titleOriginal;
            }

            return;
        }

        var parts = titleOriginal.split(" | ").map(function (part) {
            return part === "Regret Exchange" ? part : (translate(part) || part);
        });

        document.title = parts.join(" | ");
    }

    // Goes through a part of the page (or the whole page)
    function fixTree(rootNode) {
        if (rootNode.nodeType === 3) {
            fixText(rootNode);

            return;
        }

        if (rootNode.nodeType !== 1 && rootNode.nodeType !== 9) {
            return;
        }

        var walker = document.createTreeWalker(rootNode, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
            acceptNode: function (n) {
                if (n.nodeType === 1) {
                    return n.matches(TEXT_SKIP) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
                }

                return NodeFilter.FILTER_ACCEPT;
            }
        });

        var nodes = [];

        while (walker.nextNode()) {
            nodes.push(walker.currentNode);
        }

        nodes.forEach(fixText);

        var scope = rootNode.nodeType === 9 ? rootNode.body : rootNode;

        if (scope && scope.nodeType === 1) {
            if (scope.matches("[placeholder],[title],[aria-label],[alt],input")) {
                fixAttributes(scope);
            }

            scope.querySelectorAll("[placeholder],[title],[aria-label],[alt],input[type=submit],input[type=button],input[type=reset]")
                .forEach(fixAttributes);
        }
    }

    // ------------------------------------------------------------------
    // 4) Watching the page, so messages that appear later are translated too
    // ------------------------------------------------------------------
    var observer = null;
    var queue = [];
    var waiting = false;

    function flush() {
        waiting = false;

        if (!observer) {
            return;
        }

        observer.disconnect();
        queue.splice(0).forEach(function (item) {
            if (item.isConnected !== false) {
                fixTree(item);
            }
        });
        startObserver();
    }

    function startObserver() {
        if (!observer || !document.body) {
            return;
        }

        observer.observe(document.body, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ATTRS
        });
    }

    function onChange(records) {
        records.forEach(function (r) {
            if (r.type === "childList") {
                r.addedNodes.forEach(function (n) { queue.push(n); });
            } else {
                queue.push(r.target);
            }
        });

        if (!waiting) {
            waiting = true;
            window.requestAnimationFrame(flush);
        }
    }

    // ------------------------------------------------------------------
    // 5) The switch
    // ------------------------------------------------------------------
    function saved() {
        try {
            return localStorage.getItem(KEY) === "bn" ? "bn" : "en";
        } catch (e) {
            return "en";
        }
    }

    function markButtons() {
        document.querySelectorAll(".lang-switch button[data-lang]").forEach(function (b) {
            b.setAttribute("aria-pressed", b.dataset.lang === lang ? "true" : "false");
        });
    }

    function setLang(next, remember) {
        lang = next === "bn" ? "bn" : "en";

        if (remember) {
            try { localStorage.setItem(KEY, lang); } catch (e) {}
        }

        root.lang = lang;
        root.classList.toggle("lang-bn", lang === "bn");

        if (observer) {
            observer.disconnect();
        }

        if (lang === "bn") {
            if (!observer) {
                observer = new MutationObserver(onChange);
            }

            fixTitle();
            fixTree(document);
            startObserver();
        } else {
            fixTree(document);
            fixTitle();

            if (observer) {
                observer.disconnect();
                observer = null;
            }
        }

        markButtons();
    }

    function bind(holder) {
        holder.querySelectorAll("button[data-lang]").forEach(function (b) {
            // A mouse click must not focus the button (the page could scroll)
            b.addEventListener("mousedown", function (e) { e.preventDefault(); });
            b.addEventListener("click", function () { setLang(b.dataset.lang, true); });
        });
    }

    function build() {
        var existing = document.querySelector(".lang-switch");

        if (!existing) {
            // Pages without a menu (login, register ...) get a floating switch
            existing = document.createElement("div");
            existing.className = "theme-switch lang-switch floating notranslate";
            existing.setAttribute("translate", "no");
            existing.setAttribute("role", "group");
            existing.setAttribute("aria-label", "Language");
            existing.innerHTML =
                '<button type="button" data-lang="en" title="English" aria-pressed="false">EN</button>' +
                '<button type="button" data-lang="bn" title="বাংলা" aria-pressed="false">বাং</button>';
            document.body.appendChild(existing);
        }

        bind(existing);
        setLang(saved(), false);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", build);
    } else {
        build();
    }
})();
