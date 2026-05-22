<?php
// This file should be included in the main file and also work for AJAX requests
if ($selectedEmployee && !empty($employeeResponses)): ?>
    <div class="employee-responses-section">
        <div class="question-block">
            <div class="employee-header">
                <div class="employee-info">
                    <div class="employee-avatar">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div class="employee-details">
                        <h3><?= htmlspecialchars($selectedEmployee['first_name'] . ' ' . $selectedEmployee['last_name']) ?></h3>
                        <div class="employee-meta">
                            <?= htmlspecialchars($selectedEmployee['department']) ?> • 
                            <?= htmlspecialchars($selectedEmployee['position']) ?> • 
                            Submitted: <?= date('M j, Y g:i A', strtotime($selectedEmployee['submitted_at'])) ?>
                        </div>
                    </div>
                </div>
                <button type="button" class="close-employee" onclick="closeEmployeeResponses()">
                    <i class="fas fa-times"></i>
                    Close
                </button>
            </div>

            <h2 class="section-title">
                <i class="fas fa-comments"></i>
                Individual Responses
            </h2>

            <?php
            // Group employee responses by question
            $employeeGrouped = [];
            foreach ($employeeResponses as $r) {
                $qid = $r['question_id'];
                if (!isset($employeeGrouped[$qid])) {
                    $employeeGrouped[$qid] = [
                        'text' => $r['question_text'],
                        'type' => $r['question_type'],
                        'responses' => []
                    ];
                }
                $employeeGrouped[$qid]['responses'][] = $r;
            }
            ?>

            <?php $questionNumber = 1; ?>
            <?php foreach ($employeeGrouped as $qid => $qdata): ?>
                <div class="question-block" style="margin-top: 1.5rem;">
                    <div class="question-title">
                        <span class="question-number"><?= $questionNumber++ ?></span>
                        <span><?= htmlspecialchars($qdata['text']) ?></span>
                    </div>

                    <div class="question-stats">
                        <div class="stat-badge">
                            Type: <span class="value"><?= ucfirst(str_replace('_', ' ', $qdata['type'])) ?></span>
                        </div>
                    </div>

                    <div class="response-summary">
                        <?php foreach ($qdata['responses'] as $resp): ?>
                            <?php if ($qdata['type'] === 'multiple_choice'): ?>
                                <div class="choice-summary">
                                    <div class="choice-option">
                                        <span class="choice-text">Selected: <?= htmlspecialchars($resp['option_text'] ?? 'No option selected') ?></span>
                                    </div>
                                </div>
                            <?php elseif ($qdata['type'] === 'rating'): ?>
                                <div class="rating-summary">
                                    <div class="rating-info">
                                        <h4><i class="fas fa-star"></i> Rating Given</h4>
                                        <div class="avg-rating">
                                            <?= $resp['rating_value'] ?>/5
                                            <div class="rating-stars">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="fas fa-star" style="color: <?= $i <= $resp['rating_value'] ? 'var(--warning)' : 'var(--text-muted)' ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="text-responses">
                                    <div class="text-response">
                                        <div class="text-response-content">
                                            <?= nl2br(htmlspecialchars($resp['response_text'] ?? 'No response provided')) ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>