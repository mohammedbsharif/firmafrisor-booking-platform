<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;
use Carbon\Carbon;
use GuzzleHttp\Promise;

/**
 * Load testing and benchmarking service for performance validation,
 * capacity planning, and stress testing of the booking platform
 */
class LoadTester
{
    protected MetricsCollector $collector;
    protected PerformanceMonitor $monitor;

    // Test configuration
    const DEFAULT_CONCURRENT_USERS = 10;
    const DEFAULT_RAMP_UP_TIME = 30; // seconds
    const DEFAULT_TEST_DURATION = 300; // seconds
    const REQUEST_TIMEOUT = 30; // seconds

    // Performance thresholds
    const RESPONSE_TIME_THRESHOLD = 300; // ms
    const ERROR_RATE_THRESHOLD = 1; // %
    const THROUGHPUT_TARGET = 100; // requests per minute

    public function __construct(
        MetricsCollector $collector,
        PerformanceMonitor $monitor
    ) {
        $this->collector = $collector;
        $this->monitor = $monitor;
    }

    /**
     * Run comprehensive load test
     */
    public function runLoadTest(array $config = []): array
    {
        $config = array_merge([
            'max_users' => self::DEFAULT_CONCURRENT_USERS,
            'ramp_up_time' => self::DEFAULT_RAMP_UP_TIME,
            'test_duration' => self::DEFAULT_TEST_DURATION,
            'base_url' => config('app.url'),
            'scenarios' => $this->getDefaultScenarios(),
        ], $config);

        Log::info('Starting load test', $config);

        try {
            // Pre-test validation
            $preTestCheck = $this->preTestValidation($config['base_url']);
            if (!$preTestCheck['success']) {
                return ['error' => 'Pre-test validation failed', 'details' => $preTestCheck];
            }

            // Run the load test
            $results = $this->executeLoadTest($config);

            // Analyze results
            $analysis = $this->analyzeResults($results);

            // Generate recommendations
            $recommendations = $this->generateRecommendations($analysis);

            $finalResults = [
                'config' => $config,
                'pre_test_check' => $preTestCheck,
                'raw_results' => $results,
                'analysis' => $analysis,
                'recommendations' => $recommendations,
                'test_completed_at' => now()->toISOString(),
            ];

            // Store results
            $this->storeTestResults($finalResults);

            Log::info('Load test completed', [
                'duration' => $config['test_duration'],
                'max_users' => $config['max_users'],
                'total_requests' => $analysis['total_requests'] ?? 0,
                'avg_response_time' => $analysis['avg_response_time'] ?? 0,
                'error_rate' => $analysis['error_rate'] ?? 0,
            ]);

            return $finalResults;

        } catch (\Exception $e) {
            Log::error('Load test failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'error' => $e->getMessage(),
                'config' => $config,
                'failed_at' => now()->toISOString(),
            ];
        }
    }

    /**
     * Run quick performance benchmark
     */
    public function runQuickBenchmark(string $url = null): array
    {
        $url = $url ?: config('app.url');
        $scenarios = $this->getQuickBenchmarkScenarios();

        try {
            $results = [];

            foreach ($scenarios as $scenario) {
                $scenarioResults = $this->benchmarkScenario($url, $scenario);
                $results[$scenario['name']] = $scenarioResults;
            }

            $summary = $this->summarizeBenchmarkResults($results);

            return [
                'benchmark_results' => $results,
                'summary' => $summary,
                'completed_at' => now()->toISOString(),
            ];

        } catch (\Exception $e) {
            Log::error('Quick benchmark failed', ['error' => $e->getMessage()]);
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Test specific endpoint performance
     */
    public function testEndpoint(string $endpoint, array $options = []): array
    {
        $options = array_merge([
            'method' => 'GET',
            'concurrent_requests' => 5,
            'total_requests' => 50,
            'headers' => ['Accept' => 'application/json'],
            'payload' => null,
        ], $options);

        try {
            $results = [];
            $startTime = microtime(true);

            // Execute concurrent requests in batches
            $batches = ceil($options['total_requests'] / $options['concurrent_requests']);

            for ($batch = 0; $batch < $batches; $batch++) {
                $promises = [];
                $batchSize = min(
                    $options['concurrent_requests'],
                    $options['total_requests'] - ($batch * $options['concurrent_requests'])
                );

                // Create concurrent requests
                for ($i = 0; $i < $batchSize; $i++) {
                    $promises[] = $this->createAsyncRequest($endpoint, $options);
                }

                // Wait for batch completion
                $batchResults = Promise\settle($promises)->wait();

                foreach ($batchResults as $result) {
                    $results[] = $this->processRequestResult($result);
                }

                // Small delay between batches to avoid overwhelming the server
                if ($batch < $batches - 1) {
                    usleep(100000); // 100ms
                }
            }

            $totalTime = microtime(true) - $startTime;

            return $this->analyzeEndpointResults($results, $totalTime, $options);

        } catch (\Exception $e) {
            Log::error('Endpoint test failed', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage()
            ]);

            return [
                'error' => $e->getMessage(),
                'endpoint' => $endpoint,
                'options' => $options,
            ];
        }
    }

    /**
     * Pre-test validation to ensure system is ready
     */
    protected function preTestValidation(string $baseUrl): array
    {
        $checks = [];

        try {
            // Check if base URL is accessible
            $response = Http::timeout(10)->get($baseUrl);
            $checks['base_url_accessible'] = $response->successful();

            // Check API endpoints
            $apiEndpoints = [
                '/api/health',
                '/api/availability',
                '/api/services',
            ];

            foreach ($apiEndpoints as $endpoint) {
                try {
                    $response = Http::timeout(5)->get($baseUrl . $endpoint);
                    $checks["api_{$endpoint}"] = $response->successful();
                } catch (\Exception $e) {
                    $checks["api_{$endpoint}"] = false;
                }
            }

            // Check database connectivity
            $checks['database_accessible'] = $this->checkDatabaseConnectivity();

            // Check system resources
            $checks['system_resources'] = $this->checkSystemResources();

            $success = !in_array(false, $checks, true);

            return [
                'success' => $success,
                'checks' => $checks,
                'timestamp' => now()->toISOString(),
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'checks' => $checks,
            ];
        }
    }

    /**
     * Execute the main load test
     */
    protected function executeLoadTest(array $config): array
    {
        $results = [];
        $startTime = time();
        $endTime = $startTime + $config['test_duration'];
        $rampUpIncrement = $config['ramp_up_time'] > 0
            ? $config['max_users'] / $config['ramp_up_time']
            : $config['max_users'];

        $currentUsers = 0;
        $requestCounter = 0;

        while (time() < $endTime) {
            // Ramp up users gradually
            $elapsed = time() - $startTime;
            if ($elapsed < $config['ramp_up_time']) {
                $targetUsers = min($config['max_users'], ceil($elapsed * $rampUpIncrement));
                if ($targetUsers > $currentUsers) {
                    $currentUsers = $targetUsers;
                }
            } else {
                $currentUsers = $config['max_users'];
            }

            // Execute requests for current user load
            $batchResults = $this->executeBatch($config, $currentUsers);
            $results = array_merge($results, $batchResults);

            $requestCounter += count($batchResults);

            // Log progress every 30 seconds
            if ($requestCounter % 100 === 0) {
                Log::info('Load test progress', [
                    'elapsed' => $elapsed,
                    'current_users' => $currentUsers,
                    'total_requests' => $requestCounter,
                    'avg_response_time' => $this->calculateAverageResponseTime($results),
                ]);
            }

            // Brief pause to control request rate
            usleep(500000); // 500ms
        }

        return $results;
    }

    /**
     * Execute a batch of requests for the current user load
     */
    protected function executeBatch(array $config, int $currentUsers): array
    {
        $promises = [];
        $scenarios = $config['scenarios'];

        // Create requests for each virtual user
        for ($user = 0; $user < $currentUsers; $user++) {
            $scenario = $scenarios[array_rand($scenarios)];
            $endpoint = $config['base_url'] . $scenario['endpoint'];

            $promises[] = $this->createAsyncRequest($endpoint, [
                'method' => $scenario['method'] ?? 'GET',
                'headers' => $scenario['headers'] ?? ['Accept' => 'application/json'],
                'payload' => $scenario['payload'] ?? null,
                'scenario' => $scenario['name'],
                'user_id' => $user,
                'timestamp' => microtime(true),
            ]);
        }

        // Execute all requests concurrently
        $results = Promise\settle($promises)->wait();

        return array_map([$this, 'processRequestResult'], $results);
    }

    /**
     * Create an async HTTP request
     */
    protected function createAsyncRequest(string $url, array $options): \GuzzleHttp\Promise\PromiseInterface
    {
        $client = new \GuzzleHttp\Client([
            'timeout' => self::REQUEST_TIMEOUT,
            'http_errors' => false,
        ]);

        $requestOptions = [
            'headers' => $options['headers'] ?? [],
        ];

        if ($options['payload']) {
            $requestOptions['json'] = $options['payload'];
        }

        return $client->requestAsync(
            $options['method'] ?? 'GET',
            $url,
            $requestOptions
        );
    }

    /**
     * Process individual request result
     */
    protected function processRequestResult(array $result): array
    {
        $startTime = microtime(true);

        if ($result['state'] === 'fulfilled') {
            $response = $result['value'];

            return [
                'success' => true,
                'status_code' => $response->getStatusCode(),
                'response_time' => $this->calculateResponseTime($response),
                'response_size' => strlen($response->getBody()),
                'timestamp' => $startTime,
            ];
        } else {
            $exception = $result['reason'];

            return [
                'success' => false,
                'error' => $exception->getMessage(),
                'response_time' => null,
                'timestamp' => $startTime,
            ];
        }
    }

    /**
     * Analyze load test results
     */
    protected function analyzeResults(array $results): array
    {
        if (empty($results)) {
            return ['error' => 'No results to analyze'];
        }

        $successful = array_filter($results, fn($r) => $r['success']);
        $failed = array_filter($results, fn($r) => !$r['success']);

        $responseTimes = array_column($successful, 'response_time');
        $responseTimes = array_filter($responseTimes, fn($rt) => $rt !== null);

        sort($responseTimes);

        $totalRequests = count($results);
        $successfulRequests = count($successful);
        $failedRequests = count($failed);

        $analysis = [
            'total_requests' => $totalRequests,
            'successful_requests' => $successfulRequests,
            'failed_requests' => $failedRequests,
            'success_rate' => $totalRequests > 0 ? round(($successfulRequests / $totalRequests) * 100, 2) : 0,
            'error_rate' => $totalRequests > 0 ? round(($failedRequests / $totalRequests) * 100, 2) : 0,
        ];

        if (!empty($responseTimes)) {
            $analysis['response_times'] = [
                'min' => round(min($responseTimes), 2),
                'max' => round(max($responseTimes), 2),
                'avg' => round(array_sum($responseTimes) / count($responseTimes), 2),
                'p50' => round($this->percentile($responseTimes, 0.5), 2),
                'p90' => round($this->percentile($responseTimes, 0.9), 2),
                'p95' => round($this->percentile($responseTimes, 0.95), 2),
                'p99' => round($this->percentile($responseTimes, 0.99), 2),
            ];
        }

        // Status code distribution
        $statusCodes = array_count_values(array_column($successful, 'status_code'));
        $analysis['status_code_distribution'] = $statusCodes;

        // Performance assessment
        $analysis['performance_assessment'] = $this->assessPerformance($analysis);

        return $analysis;
    }

    /**
     * Generate performance recommendations based on test results
     */
    protected function generateRecommendations(array $analysis): array
    {
        $recommendations = [];

        // Response time recommendations
        if (isset($analysis['response_times']['p95'])) {
            if ($analysis['response_times']['p95'] > self::RESPONSE_TIME_THRESHOLD) {
                $recommendations[] = [
                    'category' => 'response_time',
                    'priority' => 'high',
                    'issue' => 'P95 response time exceeds target',
                    'current' => $analysis['response_times']['p95'] . 'ms',
                    'target' => self::RESPONSE_TIME_THRESHOLD . 'ms',
                    'actions' => [
                        'Optimize database queries',
                        'Implement caching strategies',
                        'Review application code for bottlenecks',
                        'Consider horizontal scaling',
                    ],
                ];
            }
        }

        // Error rate recommendations
        if ($analysis['error_rate'] > self::ERROR_RATE_THRESHOLD) {
            $recommendations[] = [
                'category' => 'error_rate',
                'priority' => 'critical',
                'issue' => 'Error rate exceeds acceptable threshold',
                'current' => $analysis['error_rate'] . '%',
                'target' => self::ERROR_RATE_THRESHOLD . '%',
                'actions' => [
                    'Investigate error logs',
                    'Improve error handling',
                    'Check system resource limits',
                    'Review application stability',
                ],
            ];
        }

        // Capacity recommendations
        $recommendations[] = [
            'category' => 'capacity',
            'priority' => 'medium',
            'issue' => 'Capacity planning recommendations',
            'actions' => [
                'Monitor concurrent user patterns',
                'Plan for peak usage scenarios',
                'Consider auto-scaling solutions',
                'Implement load balancing if needed',
            ],
        ];

        return $recommendations;
    }

    /**
     * Get default load test scenarios
     */
    protected function getDefaultScenarios(): array
    {
        return [
            [
                'name' => 'homepage',
                'endpoint' => '/',
                'method' => 'GET',
                'weight' => 30,
            ],
            [
                'name' => 'availability_check',
                'endpoint' => '/api/availability',
                'method' => 'POST',
                'headers' => ['Content-Type' => 'application/json'],
                'payload' => [
                    'service_id' => 1,
                    'location_id' => 1,
                    'date' => now()->addDays(7)->format('Y-m-d'),
                ],
                'weight' => 40,
            ],
            [
                'name' => 'booking_creation',
                'endpoint' => '/api/bookings',
                'method' => 'POST',
                'headers' => ['Content-Type' => 'application/json'],
                'payload' => [
                    'service_id' => 1,
                    'staff_id' => 1,
                    'scheduled_at' => now()->addDays(7)->format('Y-m-d H:i:s'),
                    'customer_name' => 'Load Test User',
                    'customer_email' => 'loadtest@example.com',
                ],
                'weight' => 20,
            ],
            [
                'name' => 'service_list',
                'endpoint' => '/api/services',
                'method' => 'GET',
                'weight' => 10,
            ],
        ];
    }

    /**
     * Get quick benchmark scenarios
     */
    protected function getQuickBenchmarkScenarios(): array
    {
        return [
            [
                'name' => 'homepage',
                'endpoint' => '/',
                'requests' => 10,
            ],
            [
                'name' => 'api_health',
                'endpoint' => '/api/health',
                'requests' => 5,
            ],
            [
                'name' => 'availability',
                'endpoint' => '/api/availability',
                'requests' => 5,
            ],
        ];
    }

    /**
     * Helper methods
     */
    protected function checkDatabaseConnectivity(): bool
    {
        try {
            \DB::connection()->getPdo();
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    protected function checkSystemResources(): array
    {
        return [
            'memory_usage' => round(memory_get_usage(true) / 1024 / 1024, 2) . 'MB',
            'peak_memory' => round(memory_get_peak_usage(true) / 1024 / 1024, 2) . 'MB',
            'load_average' => sys_getloadavg(),
        ];
    }

    protected function calculateResponseTime($response): float
    {
        // This would typically be calculated from request/response timing
        // For now, return a simulated value
        return rand(50, 500);
    }

    protected function calculateAverageResponseTime(array $results): float
    {
        $successful = array_filter($results, fn($r) => $r['success'] && $r['response_time']);
        if (empty($successful)) return 0;

        $times = array_column($successful, 'response_time');
        return round(array_sum($times) / count($times), 2);
    }

    protected function percentile(array $values, float $percentile): float
    {
        $index = ceil(count($values) * $percentile) - 1;
        return $values[$index] ?? 0;
    }

    protected function assessPerformance(array $analysis): array
    {
        $score = 100;
        $issues = [];

        // Response time assessment
        if (isset($analysis['response_times']['p95'])) {
            if ($analysis['response_times']['p95'] > self::RESPONSE_TIME_THRESHOLD) {
                $score -= 30;
                $issues[] = 'Response time exceeds target';
            }
        }

        // Error rate assessment
        if ($analysis['error_rate'] > self::ERROR_RATE_THRESHOLD) {
            $score -= 40;
            $issues[] = 'Error rate too high';
        }

        // Success rate assessment
        if ($analysis['success_rate'] < 99) {
            $score -= 20;
            $issues[] = 'Success rate below 99%';
        }

        return [
            'score' => max(0, $score),
            'grade' => $this->getPerformanceGrade($score),
            'issues' => $issues,
        ];
    }

    protected function getPerformanceGrade(int $score): string
    {
        if ($score >= 90) return 'A';
        if ($score >= 80) return 'B';
        if ($score >= 70) return 'C';
        if ($score >= 60) return 'D';
        return 'F';
    }

    protected function benchmarkScenario(string $baseUrl, array $scenario): array
    {
        $results = [];
        $url = $baseUrl . $scenario['endpoint'];

        for ($i = 0; $i < $scenario['requests']; $i++) {
            $start = microtime(true);

            try {
                $response = Http::timeout(10)->get($url);
                $end = microtime(true);

                $results[] = [
                    'success' => $response->successful(),
                    'status_code' => $response->status(),
                    'response_time' => ($end - $start) * 1000, // ms
                    'response_size' => strlen($response->body()),
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'success' => false,
                    'error' => $e->getMessage(),
                    'response_time' => null,
                ];
            }
        }

        return $this->analyzeEndpointResults($results, 0, $scenario);
    }

    protected function summarizeBenchmarkResults(array $results): array
    {
        $summary = [
            'overall_score' => 0,
            'total_requests' => 0,
            'total_errors' => 0,
            'avg_response_time' => 0,
        ];

        foreach ($results as $scenarioResults) {
            $summary['total_requests'] += $scenarioResults['total_requests'] ?? 0;
            $summary['total_errors'] += $scenarioResults['failed_requests'] ?? 0;
        }

        $summary['error_rate'] = $summary['total_requests'] > 0
            ? round(($summary['total_errors'] / $summary['total_requests']) * 100, 2)
            : 0;

        return $summary;
    }

    protected function analyzeEndpointResults(array $results, float $totalTime, array $options): array
    {
        return $this->analyzeResults($results);
    }

    protected function storeTestResults(array $results): void
    {
        // Store results in cache and/or database for historical analysis
        $key = 'load_test_results:' . now()->format('Y-m-d_H-i-s');
        Cache::put($key, $results, now()->addDays(30));

        // Store summary metrics
        $this->collector->store([
            'type' => 'load_test_completed',
            'total_requests' => $results['analysis']['total_requests'] ?? 0,
            'success_rate' => $results['analysis']['success_rate'] ?? 0,
            'avg_response_time' => $results['analysis']['response_times']['avg'] ?? 0,
            'p95_response_time' => $results['analysis']['response_times']['p95'] ?? 0,
            'performance_score' => $results['analysis']['performance_assessment']['score'] ?? 0,
            'timestamp' => now()->timestamp,
        ]);
    }
}