import torch
import torch.nn as nn
import torch.optim as optim
from torch.utils.data import Dataset, DataLoader
import click
import os

class ChurchBookDataset(Dataset):
    def __init__(self, data_dir):
        self.data_dir = data_dir
        # TODO: self.images = ...
        # TODO: self.labels = ...

    def __len__(self):
        return 0 # Placeholder

    def __getitem__(self, idx):
        return torch.zeros(1), "placeholder"

class OCRModel(nn.Module):
    def __init__(self, vocab_size):
        super(OCRModel, self).__init__()
        # CNN (Feature Extraction)
        self.cnn = nn.Sequential(
            nn.Conv2d(1, 32, kernel_size=3, stride=1, padding=1),
            nn.ReLU(),
            nn.MaxPool2d(2, 2)
        )
        # RNN (Sequence Modeling)
        self.rnn = nn.LSTM(input_size=32, hidden_size=64, num_layers=2, bidirectional=True)
        # Linear (Classification)
        self.fc = nn.Linear(128, vocab_size)

    def forward(self, x):
        # x shape: [batch, 1, H, W]
        features = self.cnn(x)
        features = features.squeeze(2) # Assume H becomes 1 after pooling
        features = features.permute(2, 0, 1) # [W, batch, channels]
        output, _ = self.rnn(features)
        output = self.fc(output)
        return output

@click.command()
@click.option('--data_dir', default='./data', help='Directory containing training data')
@click.option('--epochs', default=10, help='Number of epochs to train')
def train(data_dir, epochs):
    """Train the HTR model."""
    print(f"Training on data from {data_dir} for {epochs} epochs...")
    
    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    print(f"Using device: {device}")

    # TODO: Initialize Dataset, DataLoader, Model, Loss, Optimizer
    # TODO: Training Loop
    # TODO: Save Model to ONNX

if __name__ == '__main__':
    train()
