#include <Arduino.h>

// MQ5 Sensor Pin (Analog Input)
#define MQ5_PIN 34  // Change this to your actual pin

// Calibration values
#define MQ5_CALIBRATION_SAMPLE_TIMES 50
#define MQ5_READ_SAMPLE_INTERVAL 50  // ms

// Global variable to store calibration value
float calibrationValue = 0.0;

// Function to read MQ5 analog value
int readMQ5Analog() {
  int sum = 0;
  for (int i = 0; i < MQ5_CALIBRATION_SAMPLE_TIMES; i++) {
    sum += analogRead(MQ5_PIN);
    delay(MQ5_READ_SAMPLE_INTERVAL);
  }
  return sum / MQ5_CALIBRATION_SAMPLE_TIMES;
}

// Function to convert analog value to gas concentration (PPM estimate)
float convertToPPM(int analogValue) {
  // MQ5 typical sensitivity values
  // This is a simplified conversion - adjust according to your calibration
  float voltage = (analogValue / 4095.0) * 3.3;  // Convert to voltage (0-3.3V)
  
  // Simplified formula for PPM
  // For better accuracy, use the datasheet values and calibration curve
  float ppm = pow(10, (log10(voltage) - 0.9) / -0.5);
  
  return ppm > 0 ? ppm : 0;
}

// Setup function - runs once
void setup() {
  // Initialize serial communication
  Serial.begin(9600);
  delay(1000);
  
  Serial.println("\n\n===========================================");
  Serial.println("MQ5 Gas Sensor - Initialization");
  Serial.println("===========================================");
  
  pinMode(MQ5_PIN, INPUT);
  
  // Display pin information
  Serial.print("MQ5 Sensor connected to pin: ");
  Serial.println(MQ5_PIN);
  Serial.println("\nCalibrating sensor... Please wait 3 seconds");
  Serial.println("Keep the sensor in clean air for accurate calibration");
  
  delay(3000);
  
  // Perform calibration
  Serial.println("\nReading baseline value...");
  calibrationValue = readMQ5Analog();
  
  Serial.print("Calibration complete!");
  Serial.print("Baseline analog value: ");
  Serial.println(calibrationValue);
  Serial.println("===========================================\n");
}

// Loop function - runs repeatedly
void loop() {
  // Read analog value from MQ5
  int analogValue = analogRead(MQ5_PIN);
  
  // Convert to voltage
  float voltage = (analogValue / 4095.0) * 3.3;
  
  // Calculate PPM (simplified conversion)
  float ppm = convertToPPM(analogValue);
  
String gasLevel;

if (analogValue < 500) {
  gasLevel = "LOW - Normal Air";
} else if (analogValue < 1500) {
  gasLevel = "MEDIUM - Some Gas Detected";
} else if (analogValue < 2500) {
  gasLevel = "HIGH - High Gas Concentration";
} else {
  gasLevel = "CRITICAL - Very High Gas Concentration";
}
  
  // Print sensor data
  Serial.println("\n--- MQ5 Sensor Output ---");
  Serial.print("Raw Analog Value: ");
  Serial.println(analogValue);
  
  Serial.print("Voltage (V): ");
  Serial.println(voltage, 3);
  
  Serial.print("Estimated PPM: ");
  Serial.println(ppm, 2);
  
  Serial.print("Gas Level: ");
  Serial.println(gasLevel);
  
  Serial.println("------------------------");
  
  // Wait before next reading
  delay(2000);  // Read every 2 seconds
}
