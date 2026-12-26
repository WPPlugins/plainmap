/* The Maps list: copy a shortcode, and ask before deleting a map. */
(function () {
	"use strict";
	var words = window.PlainmapList || {};
	document.addEventListener("click", function (e) {
		var copy = e.target.closest(".plainmap-copy");
		if (copy) {
			var input = copy.parentNode.querySelector("input");
			if (input) {
				input.select();
				var done = function () {
					var was = copy.textContent;
					copy.textContent = words.copied || "Copied";
					setTimeout(function () {
						copy.textContent = was;
					}, 1600);
				};
				if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(input.value).then(done, function () {});
				else if (document.execCommand("copy")) done();
			}
			return;
		}
		var del = e.target.closest("[data-confirm]");
		if (del && !window.confirm(words.confirm || "Delete this map?")) e.preventDefault();
	});
})();
