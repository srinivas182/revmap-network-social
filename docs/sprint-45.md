# Sprint 45: photos from a CRM arrive

Found by walking story 4 for real, and by our own monitor (Ideas and issues), on 27 December 2026.

**What was wrong:** the program that fetches a file from an outside address (photos and floor plans of a CRM, "Start from my website" of an advert) gave our web client an option that its new version refuses. Every such file failed. The tests did not see it, because they use fake answers, and a fake answer accepts everything.

**Now:** the option is gone. A file that is too big is stopped on the way in another manner, with the same words for the agent. The address we checked is still the only one that is used, so nobody can lead us into our own network.

**So that it cannot come back:** `tests/Unit/OutsideFileTest.php` asks the real client if it accepts our options.
